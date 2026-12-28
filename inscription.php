<?php
declare(strict_types=1);

/*
 * Création d'un compte.
 *
 * Deux lignes sont écrites : la fiche du membre dans « membre », puis ses
 * identifiants dans « utilisateur ». Les deux sont enfermées dans une
 * transaction — un compte sans fiche, ou l'inverse, n'aurait aucun sens.
 *
 * Le mot de passe n'est jamais stocké en clair : password_hash() en calcule
 * une empreinte qu'on ne sait pas inverser.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

demarrer_session();

// Formule éventuellement choisie sur la page Tarifs avant la création du compte.
$formule_choisie = (int) ($_GET['formule'] ?? $_POST['formule'] ?? 0);
$apres_inscription = $formule_choisie > 0 ? 'souscrire.php?formule=' . $formule_choisie : 'planning.php';

if (est_connecte()) {
    rediriger(est_admin() ? 'dashboard.php' : $apres_inscription);
}

const MOT_DE_PASSE_MIN = 8;

$erreurs = [];
$saisie  = ['nom' => '', 'email' => '', 'telephone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saisie = [
        'nom'       => trim((string) ($_POST['nom'] ?? '')),
        'email'     => trim((string) ($_POST['email'] ?? '')),
        'telephone' => trim((string) ($_POST['telephone'] ?? '')),
    ];
    $mot_de_passe = (string) ($_POST['mot_de_passe'] ?? '');
    $confirmation = (string) ($_POST['confirmation'] ?? '');

    if (!csrf_valide($_POST['jeton'] ?? null)) {
        $erreurs['general'] = 'Ta session a expiré. Recharge la page et réessaie.';
    } else {
        if ($saisie['nom'] === '') {
            $erreurs['nom'] = 'Indique ton nom et ton prénom.';
        } elseif (mb_strlen($saisie['nom']) > 80) {
            $erreurs['nom'] = '80 caractères au maximum.';
        }

        if ($saisie['email'] === '' || !filter_var($saisie['email'], FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Donne une adresse e-mail valide.';
        } elseif (mb_strlen($saisie['email']) > 180) {
            $erreurs['email'] = 'Adresse trop longue.';
        }

        // Le téléphone est facultatif : la colonne accepte NULL.
        if ($saisie['telephone'] !== '' && !preg_match('/^[0-9 .+()-]{6,25}$/', $saisie['telephone'])) {
            $erreurs['telephone'] = 'Numéro invalide (chiffres, espaces, points).';
        }

        if (mb_strlen($mot_de_passe) < MOT_DE_PASSE_MIN) {
            $erreurs['mot_de_passe'] = MOT_DE_PASSE_MIN . ' caractères minimum.';
        }
        if ($confirmation !== $mot_de_passe) {
            $erreurs['confirmation'] = 'Les deux mots de passe sont différents.';
        }

        if ($erreurs === []) {
            try {
                $pdo = connexion_bdd();

                // Vérification avant écriture, pour un message clair plutôt
                // que l'erreur 1062 renvoyée par la contrainte UNIQUE.
                $requete = $pdo->prepare('SELECT id FROM utilisateur WHERE email = :email');
                $requete->execute([':email' => $saisie['email']]);
                if ($requete->fetch() !== false) {
                    $erreurs['email'] = 'Un compte existe déjà avec cette adresse.';
                }

                if ($erreurs === []) {
                    $pdo->beginTransaction();
                    try {
                        $requete = $pdo->prepare(
                            "INSERT INTO membre (nom, email, telephone, date_inscription, statut)
                             VALUES (:nom, :email, :telephone, CURDATE(), 'actif')"
                        );
                        $requete->execute([
                            ':nom'       => $saisie['nom'],
                            ':email'     => $saisie['email'],
                            ':telephone' => $saisie['telephone'] !== '' ? $saisie['telephone'] : null,
                        ]);
                        $membre_id = (int) $pdo->lastInsertId();

                        $requete = $pdo->prepare(
                            "INSERT INTO utilisateur (email, mot_de_passe_hash, role, membre_id)
                             VALUES (:email, :hash, 'membre', :membre)"
                        );
                        $requete->execute([
                            ':email'  => $saisie['email'],
                            ':hash'   => password_hash($mot_de_passe, PASSWORD_DEFAULT),
                            ':membre' => $membre_id,
                        ]);
                        $utilisateur_id = (int) $pdo->lastInsertId();

                        $pdo->commit();
                    } catch (Throwable $erreur) {
                        $pdo->rollBack();
                        throw $erreur;
                    }

                    // Compte créé : on connecte directement la personne.
                    session_regenerate_id(true);
                    $_SESSION['connecte']       = true;
                    $_SESSION['utilisateur_id'] = $utilisateur_id;
                    $_SESSION['email']          = $saisie['email'];
                    $_SESSION['role']           = 'membre';
                    $_SESSION['membre_id']      = $membre_id;
                    $_SESSION['nom']            = $saisie['nom'];

                    definir_flash('succes', 'Bienvenue ' . $saisie['nom'] . ' ! Ton compte est créé.');
                    rediriger($apres_inscription);
                }
            } catch (PDOException $erreur) {
                if ((int) ($erreur->errorInfo[1] ?? 0) === 1062) {
                    $erreurs['email'] = 'Cette adresse est déjà utilisée.';
                } else {
                    error_log('FITZONE inscription : ' . $erreur->getMessage());
                    $erreurs['general'] = "La création du compte a échoué. Réessaie dans quelques instants.";
                }
            } catch (Throwable $erreur) {
                error_log('FITZONE inscription : ' . $erreur->getMessage());
                $erreurs['general'] = "La création du compte a échoué. Réessaie dans quelques instants.";
            }
        }
    }

    if ($erreurs !== []) {
        http_response_code(422);
    }
}

$valeur = static fn (string $cle): string => (string) ($saisie[$cle] ?? '');

$titre_page  = 'Créer un compte';
$page_active = 'connexion';
$css_page    = ['compte.css'];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu" class="page-compte">
        <section class="carte-compte" aria-labelledby="titre-inscription">
            <h1 id="titre-inscription">Créer un compte</h1>
            <p class="carte-compte__intro">Quelques secondes, et tu peux réserver tes séances en ligne.</p>

            <?php if (isset($erreurs['general'])): ?>
                <p class="alerte" role="alert"><?= e($erreurs['general']) ?></p>
            <?php endif; ?>

            <form method="post" action="inscription.php" class="formulaire-compte">
                <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                <?php if ($formule_choisie > 0): ?>
                    <input type="hidden" name="formule" value="<?= $formule_choisie ?>">
                <?php endif; ?>

                <div class="champ-compte<?= isset($erreurs['nom']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="nom">Nom et prénom</label>
                    <input type="text" id="nom" name="nom" maxlength="80" value="<?= e($valeur('nom')) ?>" required autocomplete="name" autofocus<?= isset($erreurs['nom']) ? ' aria-invalid="true" aria-describedby="err-nom"' : '' ?>>
                    <?php if (isset($erreurs['nom'])): ?><p class="champ-compte__erreur" id="err-nom"><?= e($erreurs['nom']) ?></p><?php endif; ?>
                </div>

                <div class="champ-compte<?= isset($erreurs['email']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="email">Adresse e-mail</label>
                    <input type="email" id="email" name="email" maxlength="180" value="<?= e($valeur('email')) ?>" required autocomplete="email"<?= isset($erreurs['email']) ? ' aria-invalid="true" aria-describedby="err-email"' : '' ?>>
                    <?php if (isset($erreurs['email'])): ?><p class="champ-compte__erreur" id="err-email"><?= e($erreurs['email']) ?></p><?php endif; ?>
                </div>

                <div class="champ-compte<?= isset($erreurs['telephone']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="telephone">Téléphone <span class="champ-compte__option">(facultatif)</span></label>
                    <input type="tel" id="telephone" name="telephone" maxlength="25" value="<?= e($valeur('telephone')) ?>" autocomplete="tel"<?= isset($erreurs['telephone']) ? ' aria-invalid="true" aria-describedby="err-tel"' : '' ?>>
                    <?php if (isset($erreurs['telephone'])): ?><p class="champ-compte__erreur" id="err-tel"><?= e($erreurs['telephone']) ?></p><?php endif; ?>
                </div>

                <div class="champ-compte<?= isset($erreurs['mot_de_passe']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="mot_de_passe">Mot de passe</label>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" required autocomplete="new-password"
                           minlength="<?= MOT_DE_PASSE_MIN ?>"<?= isset($erreurs['mot_de_passe']) ? ' aria-invalid="true" aria-describedby="err-mdp"' : '' ?>>
                    <?php if (isset($erreurs['mot_de_passe'])): ?>
                        <p class="champ-compte__erreur" id="err-mdp"><?= e($erreurs['mot_de_passe']) ?></p>
                    <?php else: ?>
                        <p class="champ-compte__aide"><?= MOT_DE_PASSE_MIN ?> caractères minimum.</p>
                    <?php endif; ?>
                </div>

                <div class="champ-compte<?= isset($erreurs['confirmation']) ? ' champ-compte--erreur' : '' ?>">
                    <label for="confirmation">Confirmer le mot de passe</label>
                    <input type="password" id="confirmation" name="confirmation" required autocomplete="new-password"<?= isset($erreurs['confirmation']) ? ' aria-invalid="true" aria-describedby="err-conf"' : '' ?>>
                    <?php if (isset($erreurs['confirmation'])): ?><p class="champ-compte__erreur" id="err-conf"><?= e($erreurs['confirmation']) ?></p><?php endif; ?>
                </div>

                <button type="submit" class="btn btn--primary">Créer mon compte</button>
            </form>

            <p class="carte-compte__pied">
                Déjà inscrit ? <a href="connexion.php<?= $formule_choisie > 0 ? '?formule=' . $formule_choisie : '' ?>">Se connecter</a>
            </p>
        </section>
    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
