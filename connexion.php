<?php
declare(strict_types=1);

/*
 * Connexion.
 *
 * Le mot de passe n'est jamais comparé en clair : la base ne contient que
 * son empreinte, produite par password_hash(). password_verify() rejoue le
 * calcul sur ce qui est saisi et compare les deux empreintes.
 *
 * Trois précautions importantes ici :
 *   - le message d'erreur est le même que l'adresse existe ou non, sinon il
 *     permettrait de deviner quels comptes existent ;
 *   - session_regenerate_id() change l'identifiant de session après la
 *     connexion (protection contre la fixation de session) ;
 *   - un compteur d'essais ralentit les tentatives en rafale.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

demarrer_session();

// La page Tarifs envoie ici avec ?formule=3 : on garde ce choix pour y
// revenir une fois la personne identifiée.
$formule_choisie = (int) ($_GET['formule'] ?? $_POST['formule'] ?? 0);

/** Où envoyer la personne une fois connectée. */
function destination(string $role, int $formule_choisie): string
{
    if ($role === 'admin') {
        return 'dashboard.php';
    }
    return $formule_choisie > 0 ? 'souscrire.php?formule=' . $formule_choisie : 'planning.php';
}

// Déjà connecté : inutile de revoir ce formulaire.
if (est_connecte()) {
    rediriger(destination((string) ($_SESSION['role'] ?? 'membre'), $formule_choisie));
}

const ESSAIS_MAX = 5;

$erreurs = [];
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email         = trim((string) ($_POST['email'] ?? ''));
    $mot_de_passe  = (string) ($_POST['mot_de_passe'] ?? '');
    $essais        = (int) ($_SESSION['essais_connexion'] ?? 0);

    if (!csrf_valide($_POST['jeton'] ?? null)) {
        $erreurs['general'] = 'Ta session a expiré. Recharge la page et réessaie.';
    } elseif ($essais >= ESSAIS_MAX) {
        $erreurs['general'] = 'Trop de tentatives. Ferme l\'onglet et reviens dans quelques minutes.';
    } else {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Donne une adresse e-mail valide.';
        }
        if ($mot_de_passe === '') {
            $erreurs['mot_de_passe'] = 'Saisis ton mot de passe.';
        }

        if ($erreurs === []) {
            try {
                $pdo = connexion_bdd();

                // On récupère aussi le nom du membre pour l'afficher ensuite.
                $requete = $pdo->prepare(
                    'SELECT u.id, u.email, u.mot_de_passe_hash, u.role, u.membre_id, m.nom
                       FROM utilisateur u
                       LEFT JOIN membre m ON m.id = u.membre_id
                      WHERE u.email = :email'
                );
                $requete->execute([':email' => $email]);
                $compte = $requete->fetch();

                if ($compte !== false && password_verify($mot_de_passe, $compte['mot_de_passe_hash'])) {
                    // --- Connexion acceptée ---
                    session_regenerate_id(true);

                    $_SESSION['connecte']       = true;
                    $_SESSION['utilisateur_id'] = (int) $compte['id'];
                    $_SESSION['email']          = $compte['email'];
                    $_SESSION['role']           = $compte['role'];
                    $_SESSION['membre_id']      = $compte['membre_id'] !== null ? (int) $compte['membre_id'] : null;
                    $_SESSION['nom']            = $compte['nom'] ?? 'Administration';
                    unset($_SESSION['essais_connexion']);

                    definir_flash('succes', 'Bienvenue ' . ($compte['nom'] ?? '') . ' !');
                    rediriger(destination((string) $compte['role'], $formule_choisie));
                }

                // --- Connexion refusée ---
                // Même message dans les deux cas : adresse inconnue ou mauvais
                // mot de passe. Distinguer les deux révélerait quels comptes existent.
                $_SESSION['essais_connexion'] = $essais + 1;
                $restants = ESSAIS_MAX - (int) $_SESSION['essais_connexion'];
                $erreurs['general'] = 'Adresse e-mail ou mot de passe incorrect.'
                    . ($restants > 0 && $restants <= 2 ? ' Il te reste ' . $restants . ' essai' . ($restants > 1 ? 's' : '') . '.' : '');
                usleep(300000);   // 0,3 s : ralentit les essais automatisés
            } catch (Throwable $erreur) {
                error_log('FITZONE connexion : ' . $erreur->getMessage());
                $erreurs['general'] = 'La connexion est momentanément indisponible. Réessaie dans quelques instants.';
            }
        }
    }

    if ($erreurs !== []) {
        http_response_code(422);
    }
}

$flash = lire_flash();

$titre_page  = 'Connexion';
$page_active = 'connexion';
$css_page    = ['compte.css'];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu" class="page-compte">
        <section class="carte-compte" aria-labelledby="titre-connexion">
            <h1 id="titre-connexion">Connexion</h1>
            <p class="carte-compte__intro">Accède à ton espace pour réserver tes séances.</p>

            <?php if ($flash !== null): ?>
                <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
            <?php endif; ?>
            <?php if (isset($erreurs['general'])): ?>
                <p class="alerte" role="alert"><?= e($erreurs['general']) ?></p>
            <?php endif; ?>

            <form method="post" action="connexion.php" class="formulaire-compte">
                <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                <?php if ($formule_choisie > 0): ?>
                    <input type="hidden" name="formule" value="<?= $formule_choisie ?>">
                <?php endif; ?>

                <div class="champ-compte<?= isset($erreurs['email']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="email">Adresse e-mail</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email"
                           autofocus<?= isset($erreurs['email']) ? ' aria-invalid="true" aria-describedby="err-email"' : '' ?>>
                    <?php if (isset($erreurs['email'])): ?><p class="champ-compte__erreur" id="err-email"><?= e($erreurs['email']) ?></p><?php endif; ?>
                </div>

                <div class="champ-compte<?= isset($erreurs['mot_de_passe']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="mot_de_passe">Mot de passe</label>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" required autocomplete="current-password"<?= isset($erreurs['mot_de_passe']) ? ' aria-invalid="true" aria-describedby="err-mdp"' : '' ?>>
                    <?php if (isset($erreurs['mot_de_passe'])): ?><p class="champ-compte__erreur" id="err-mdp"><?= e($erreurs['mot_de_passe']) ?></p><?php endif; ?>
                </div>

                <button type="submit" class="btn btn--primary">Se connecter</button>
            </form>

            <p class="carte-compte__pied">
                Pas encore de compte ? <a href="inscription.php<?= $formule_choisie > 0 ? '?formule=' . $formule_choisie : '' ?>">Créer un compte</a>
            </p>
        </section>
    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
