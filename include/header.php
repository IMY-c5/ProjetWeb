<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/functions.php';

// Variables à définir dans la page avant d'inclure ce fichier
$titre_page  = $titre_page  ?? 'FITZONE';
$page_active = $page_active ?? '';
$css_page    = $css_page    ?? [];   // feuilles de style propres à la page

$menu = [
    'accueil'  => ['Accueil',  'accueil.php'],
    'planning' => ['Planning', 'planning.php'],
    'tarifs'   => ['Tarifs',   'tarifs.php'],
];
if (est_connecte()) {
    if (est_admin()) {
        $menu['dashboard'] = ['Dashboard',  'dashboard.php'];
    } else {
        $menu['compte']    = ['Mon compte', 'mon-compte.php'];
    }
    $menu['deconnexion'] = ['Déconnexion',  'logout.php'];
} else {
    $menu['connexion']   = ['Connexion',    'connexion.php'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="FITZONE, salle de sport à Angers : musculation, yoga, cardio. Réserve tes séances en ligne.">
    <title><?= e($titre_page) ?> | FITZONE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/commun.css">
    <?php foreach ($css_page as $feuille): ?>
        <link rel="stylesheet" href="assets/css/<?= e($feuille) ?>">
    <?php endforeach; ?>
</head>
<body>
    <a class="skip-link" href="#contenu">Aller au contenu</a>

    <header class="header">
        <a class="logo" href="accueil.php" aria-label="FITZONE, retour à l'accueil">FITZONE</a>

        <button class="nav-toggle" type="button" aria-expanded="false"
                aria-controls="menu-principal" aria-label="Ouvrir le menu">
            <span class="nav-toggle__bar"></span>
            <span class="nav-toggle__bar"></span>
            <span class="nav-toggle__bar"></span>
        </button>

        <nav class="nav" id="menu-principal" aria-label="Navigation principale">
            <ul>
                <?php foreach ($menu as $cle => [$libelle, $url]): ?>
                    <li>
                        <a href="<?= e($url) ?>"<?= $cle === $page_active ? ' class="is-active" aria-current="page"' : '' ?>>
                            <?= e($libelle) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </header>
