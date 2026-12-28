<?php
/**
 * Point d'entree du site FITZONE.
 *
 * Apache ouvre index.php par defaut quand on demande le dossier. Sans ce
 * fichier, le serveur affiche la liste des fichiers du projet, ce qui n'est
 * ni present ni souhaitable. On redirige vers la page d'accueil plutot que
 * de recopier son contenu : un seul endroit a maintenir.
 */

declare(strict_types=1);

header('Location: accueil.php');
exit;
