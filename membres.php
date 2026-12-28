<?php
require_once __DIR__ . '/database/db.php';
session_start();

if (!isset($_SESSION["membres"])) {
    $_SESSION["membres"] = [
        [
            "nom" => "Ali Benali",
            "email" => "ali@gmail.com",
            "telephone" => "",
            "date_inscription" => "",
            "statut" => "Actif"
        ],
        [
            "nom" => "Sara Mansouri",
            "email" => "sara@gmail.com",
            "telephone" => "",
            "date_inscription" => "",
            "statut" => "Inactif"
        ],
        [
            "nom" => "Omar Karimi",
            "email" => "omar@gmail.com",
            "telephone" => "",
            "date_inscription" => "",
            "statut" => "Actif"
        ],
        [
            "nom" => "Lina Tazi",
            "email" => "lina@gmail.com",
            "telephone" => "",
            "date_inscription" => "",
            "statut" => "Inactif"
        ]
    ];
}

if (!isset($_SESSION["membres_nouveaux"])) {
    $_SESSION["membres_nouveaux"] = 0;
}

$message = "";
$erreur = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nom = trim($_POST["nom"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $telephone = trim($_POST["telephone"] ?? "");
    $date_inscription = trim($_POST["date_inscription"] ?? "");

    if ($nom === "" || $email === "") {
        $erreur = "Veuillez saisir au moins le nom et prénom ainsi que l'adresse email.";
    } else {
        $_SESSION["membres"][] = [
            "nom" => $nom,
            "email" => $email,
            "telephone" => $telephone,
            "date_inscription" => $date_inscription,
            "statut" => "Actif"
        ];
        $_SESSION["membres_nouveaux"]++;
        $message = "Le membre a bien été enregistré.";
    }
}

$recherche = trim($_GET["recherche"] ?? "");
$filtre = $_GET["filtre"] ?? "Tous";
if (!in_array($filtre, ["Tous", "Actif", "Inactif"], true)) {
    $filtre = "Tous";
}

$membres_affiches = array_filter($_SESSION["membres"], function ($membre) use ($recherche, $filtre) {
    $match_statut = ($filtre === "Tous") || (strcasecmp($membre["statut"], $filtre) === 0);

    if ($recherche === "") {
        return $match_statut;
    }

    $q = mb_strtolower($recherche);
    $nom_match = mb_strpos(mb_strtolower($membre["nom"]), $q) !== false;
    $email_match = mb_strpos(mb_strtolower($membre["email"]), $q) !== false;

    return $match_statut && ($nom_match || $email_match);
});

$total_session = count($_SESSION["membres"]);
$actifs_session = count(array_filter($_SESSION["membres"], function ($m) {
    return strcasecmp($m["statut"], "Actif") === 0;
}));

$total_affiché = 120 + ($total_session - 4);
$actifs_affichés = 85 + ($actifs_session - 2);
$nouveaux_affichés = 12 + $_SESSION["membres_nouveaux"];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FitZone - Membres</title>
</head>
<body>
    <header>
        <p class="logo">FITZONE</p>
        <span>ADMINISTRATION</span>
    </header>

    <aside>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="membres.php" class="active">Membres</a></li>
                <li><a href="abonnements.php">Abonnements</a></li>
                <li><a href="paiements.php">Paiements</a></li>
                <li><a href="cours.php">Cours</a></li>
                <li><a href="coachs.php">Coachs</a></li>
            </ul>
            <p><a href="logout.php">Déconnexion</a></p>
        </nav>

        <div>
            <p>FITZONE</p>
            <p>Dépasse tes limites, atteins tes objectifs</p>
        </div>
    </aside>

    <main>
        <h1>Gestion des membres</h1>
        <p>Consultez et gérez les adhérents</p>

        <section>
            <div>
                <strong><?php echo htmlspecialchars((string) $total_affiché); ?></strong>
                <span>Total</span>
            </div>
            <div>
                <strong><?php echo htmlspecialchars((string) $actifs_affichés); ?></strong>
                <span>Actifs</span>
            </div>
            <div>
                <strong><?php echo htmlspecialchars((string) $nouveaux_affichés); ?></strong>
                <span>Nouveaux</span>
            </div>
        </section>

        <section>
            <h2>Liste des membres</h2>

            <form action="membres.php" method="get">
                <input
                    type="search"
                    name="recherche"
                    placeholder="Rechercher un membre..."
                    value="<?php echo htmlspecialchars($recherche); ?>"
                >
                <button type="submit">Chercher</button>

                <div>
                    <a href="membres.php?filtre=Tous<?php echo $recherche !== '' ? '&amp;recherche=' . urlencode($recherche) : ''; ?>">Tous</a>
                    <a href="membres.php?filtre=Actif<?php echo $recherche !== '' ? '&amp;recherche=' . urlencode($recherche) : ''; ?>">Actif</a>
                    <a href="membres.php?filtre=Inactif<?php echo $recherche !== '' ? '&amp;recherche=' . urlencode($recherche) : ''; ?>">Inactif</a>
                </div>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>Membre</th>
                        <th>Email</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($membres_affiches)): ?>
                        <tr>
                            <td colspan="3">Aucun membre trouvé.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($membres_affiches as $membre): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($membre["nom"]); ?></td>
                                <td><?php echo htmlspecialchars($membre["email"]); ?></td>
                                <td><?php echo htmlspecialchars($membre["statut"]); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <section>
            <h2>Ajouter un membre</h2>

            <?php if ($erreur !== ""): ?>
                <p><strong><?php echo htmlspecialchars($erreur); ?></strong></p>
            <?php endif; ?>

            <?php if ($message !== ""): ?>
                <p><strong><?php echo htmlspecialchars($message); ?></strong></p>
            <?php endif; ?>

            <form action="membres.php" method="post">
                <p>
                    <label for="nom">Nom et prénom</label>
                    <input
                        type="text"
                        id="nom"
                        name="nom"
                        placeholder="Saisir..."
                        required
                    >
                </p>

                <p>
                    <label for="email">Adresse email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Saisir..."
                        required
                    >
                </p>

                <p>
                    <label for="telephone">Téléphone</label>
                    <input
                        type="tel"
                        id="telephone"
                        name="telephone"
                        placeholder="Saisir..."
                    >
                </p>

                <p>
                    <label for="date_inscription">Date d'inscription</label>
                    <input
                        type="text"
                        id="date_inscription"
                        name="date_inscription"
                        placeholder="Saisir..."
                    >
                </p>

                <button type="submit">Enregistrer le membre</button>
            </form>
        </section>
    </main>
</body>
</html>