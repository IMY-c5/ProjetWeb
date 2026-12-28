<?php
declare(strict_types=1);

/*
 * Espace du membre : son abonnement en cours, son historique et ses reçus.
 *
 * Page en lecture seule. Chaque requête filtre sur l'identifiant du membre
 * pris dans la session, jamais dans l'adresse : personne ne peut consulter
 * le compte d'un autre en changeant un numéro.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

demarrer_session();

if (!est_connecte()) {
    definir_flash('info', 'Connecte-toi pour voir ton abonnement.');
    rediriger('connexion.php');
}

$membre_id = membre_connecte_id();
if ($membre_id === null) {
    // Compte administrateur : son tableau de bord est ailleurs.
    rediriger('dashboard.php');
}

$en_cours     = null;
$abonnements  = [];
$paiements    = [];
$reservations = 0;
$erreur_bdd   = null;

try {
    $pdo = connexion_bdd();

    // Entretien, comme sur le tableau de bord : les contrats échus basculent.
    $pdo->exec("UPDATE abonnement SET statut = 'expire' WHERE statut = 'actif' AND date_fin < CURDATE()");

    // L'abonnement actif, s'il y en a un.
    $requete = $pdo->prepare(
        "SELECT a.date_debut, a.date_fin, t.nom, t.prix,
                DATEDIFF(a.date_fin, CURDATE()) AS jours_restants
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

    // Tout l'historique des contrats.
    $requete = $pdo->prepare(
        'SELECT a.date_debut, a.date_fin, a.statut, t.nom,
                DATEDIFF(a.date_fin, CURDATE()) AS jours_restants
           FROM abonnement a
           JOIN type_abonnement t ON t.id = a.type_id
          WHERE a.membre_id = :membre
          ORDER BY a.date_debut DESC'
    );
    $requete->execute([':membre' => $membre_id]);
    $abonnements = $requete->fetchAll();

    // Les encaissements, avec le lien vers le reçu quand il existe.
    $requete = $pdo->prepare(
        'SELECT p.id, p.montant, p.date_paiement, p.mode, t.nom AS formule
           FROM paiement p
           LEFT JOIN abonnement a      ON a.id = p.abonnement_id
           LEFT JOIN type_abonnement t ON t.id = a.type_id
          WHERE p.membre_id = :membre
          ORDER BY p.date_paiement DESC, p.id DESC'
    );
    $requete->execute([':membre' => $membre_id]);
    $paiements = $requete->fetchAll();

    // Les séances à venir, pour boucler la boucle.
    $requete = $pdo->prepare(
        'SELECT COUNT(*)
           FROM reservation r
           JOIN cours c ON c.id = r.cours_id
          WHERE r.membre_id = :membre
            AND TIMESTAMP(c.date_cours, c.heure) > NOW()'
    );
    $requete->execute([':membre' => $membre_id]);
    $reservations = (int) $requete->fetchColumn();
} catch (Throwable $erreur) {
    error_log('FITZONE mon-compte : ' . $erreur->getMessage());
    $erreur_bdd = 'Ton compte est momentanément indisponible. Réessaie dans quelques instants.';
}

$total_paye = 0.0;
foreach ($paiements as $paiement) {
    $total_paye += (float) $paiement['montant'];
}

$flash = lire_flash();

$titre_page  = 'Mon compte';
$page_active = 'compte';
$css_page    = ['compte.css', 'souscrire.css'];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu" class="page-compte">
        <div class="tunnel tunnel--compte">

            <!-- Abonnement en cours -->
            <section class="carte-compte recap" aria-labelledby="titre-abonnement">
                <h2 id="titre-abonnement">Mon abonnement</h2>

                <?php if ($en_cours === null): ?>
                    <p class="recap__formule">Aucun abonnement</p>
                    <p class="recap__duree">Tu peux réserver une séance dès que tu auras choisi une formule.</p>
                    <p class="recap__pied"><a href="tarifs.php">Voir les tarifs</a></p>
                <?php else: ?>
                    <?php $restants = (int) $en_cours['jours_restants']; ?>
                    <p class="recap__formule"><?= e($en_cours['nom']) ?></p>
                    <p class="recap__prix"><?= $restants ?> <span class="recap__unite">jour<?= $restants > 1 ? 's' : '' ?></span></p>
                    <p class="recap__duree">
                        <?= $restants > 1 ? 'restants' : 'restant' ?> — jusqu'au
                        <?= e((new DateTimeImmutable($en_cours['date_fin']))->format('d/m/Y')) ?>
                    </p>

                    <dl class="recap__dates">
                        <div><dt>Depuis le</dt><dd><?= e((new DateTimeImmutable($en_cours['date_debut']))->format('d/m/Y')) ?></dd></div>
                        <div><dt>Séances à venir</dt><dd><?= $reservations ?></dd></div>
                    </dl>

                    <p class="recap__pied">
                        <?php if ($restants <= 30): ?>
                            <a href="tarifs.php">Renouveler mon abonnement</a>
                        <?php else: ?>
                            <a href="planning.php">Réserver une séance</a>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </section>

            <!-- Historique -->
            <section class="carte-compte" aria-labelledby="titre-historique">
                <h1 id="titre-historique">Mon historique</h1>

                <?php if ($flash !== null): ?>
                    <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
                <?php endif; ?>
                <?php if ($erreur_bdd !== null): ?>
                    <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
                <?php endif; ?>

                <h2 class="sous-titre">Abonnements<?= $abonnements !== [] ? ' (' . count($abonnements) . ')' : '' ?></h2>

                <?php if ($abonnements === []): ?>
                    <p class="liste-vide">Aucun abonnement souscrit pour l'instant.</p>
                <?php else: ?>
                    <ul class="historique">
                        <?php foreach ($abonnements as $abonnement): ?>
                            <?php
                            $actif = $abonnement['statut'] === 'actif' && (int) $abonnement['jours_restants'] >= 0;
                            $libelle = match ($abonnement['statut']) {
                                'actif'   => $actif ? 'En cours' : 'Terminé',
                                'resilie' => 'Résilié',
                                default   => 'Terminé',
                            };
                            ?>
                            <li>
                                <span class="historique__titre"><?= e($abonnement['nom']) ?></span>
                                <span class="historique__detail">
                                    du <?= e((new DateTimeImmutable($abonnement['date_debut']))->format('d/m/Y')) ?>
                                    au <?= e((new DateTimeImmutable($abonnement['date_fin']))->format('d/m/Y')) ?>
                                </span>
                                <span class="etiquette<?= $actif ? '' : ' etiquette--complet' ?>"><?= e($libelle) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <h2 class="sous-titre">Paiements<?= $paiements !== [] ? ' — ' . e(format_prix($total_paye)) . ' au total' : '' ?></h2>

                <?php if ($paiements === []): ?>
                    <p class="liste-vide">Aucun paiement enregistré.</p>
                <?php else: ?>
                    <ul class="historique">
                        <?php foreach ($paiements as $paiement): ?>
                            <li>
                                <span class="historique__titre"><?= e(format_prix($paiement['montant'])) ?></span>
                                <span class="historique__detail">
                                    <?= e($paiement['formule'] ?? 'Abonnement supprimé') ?> —
                                    <?= e(format_date_fr($paiement['date_paiement'])) ?>
                                </span>
                                <a class="historique__lien" href="souscrire.php?recu=<?= (int) $paiement['id'] ?>">Reçu</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

        </div>
    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
