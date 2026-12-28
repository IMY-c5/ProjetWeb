<?php
declare(strict_types=1);

/*
 * En-tête commun des pages d'administration (barre du haut + menu latéral).
 * La page doit définir $titre_page et $page_active avant de l'inclure,
 * et fermer avec include/admin-footer.php.
 */
require_once __DIR__ . '/functions.php';
demarrer_session();

$titre_page  = $titre_page  ?? 'Administration';
$page_active = $page_active ?? '';
$css_page    = $css_page    ?? [];

$menu_admin = [
    'dashboard'   => ['Dashboard',   'dashboard.php'],
    'membres'     => ['Membres',     'membres.php'],
    'abonnements' => ['Abonnements', 'abonnements.php'],
    'paiements'   => ['Paiements',   'paiements.php'],
    'cours'       => ['Cours',       'cours.php'],
    'coachs'      => ['Coachs',      'coachs.php'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($titre_page) ?> | Administration FITZONE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/commun.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <?php foreach ($css_page as $feuille): ?>
        <link rel="stylesheet" href="assets/css/<?= e($feuille) ?>">
    <?php endforeach; ?>
</head>
<body>
    <a class="skip-link" href="#contenu">Aller au contenu</a>

    <header class="header">
        <a class="logo" href="accueil.php" aria-label="FITZONE, retour au site">FITZONE</a>
        <span class="header__etiquette">ADMINISTRATION</span>
    </header>

    <div class="admin">
        <aside class="admin__menu">
            <nav aria-label="Menu d'administration">
                <ul>
                    <?php foreach ($menu_admin as $cle => [$libelle, $url]): ?>
                        <li>
                            <a href="<?= e($url) ?>"<?= $cle === $page_active ? ' class="is-active" aria-current="page"' : '' ?>><?= e($libelle) ?></a>
                        </li>
                    <?php endforeach; ?>
                    <li><a class="admin__deconnexion" href="logout.php">Déconnexion</a></li>
                </ul>
            </nav>
        </aside>

        <main id="contenu" class="admin__contenu">
