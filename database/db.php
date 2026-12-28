<?php
declare(strict_types=1);


function connexion_bdd(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $fichier = __DIR__ . '/config.php';
    if (!is_file($fichier)) {
        throw new RuntimeException('Fichier include/config.php manquant : copier config.example.php en config.php.');
    }
    $config = require $fichier;

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['hote'], $config['base']);

    $pdo = new PDO($dsn, $config['utilisateur'], $config['mot_de_passe'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // erreurs SQL = exceptions
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // lignes = tableaux associatifs
        PDO::ATTR_EMULATE_PREPARES   => false,                    // vraies requêtes préparées
    ]);

    return $pdo;
}
