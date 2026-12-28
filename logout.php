<?php
declare(strict_types=1);

// Déconnexion : vide la session, supprime le cookie de session, retour à l'accueil.
session_start();
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
}
session_destroy();

header('Location: accueil.php');
exit;
