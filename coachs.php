<?php
require_once __DIR__ . '/database/db.php';
session_start();

if (!isset($_SESSION["coachs"])) {
    $_SESSION["coachs"] = [
        [
            "id" => 1,
            "nom" => "Sara Alami",
            "specialite" => "Yoga",
            "email" => "",
            "telephone" => "06 11 22 33 44",
            "cours_semaine" => 6,
            "statut" => "Actif",
            "photo" => "https://t3.ftcdn.net/jpg/03/08/07/96/360_F_308079697_UXkNJ0QjQcf7PCL9HXmlV9Am75kB9ddT.jpg"
        ],
        [
            "id" => 2,
            "nom" => "Karim Idrissi",
            "specialite" => "Musculation",
            "email" => "",
            "telephone" => "06 22 33 44 55",
            "cours_semaine" => 9,
            "statut" => "Actif",
            "photo" => "https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRR_wIanibunu6Xl6ZEtJuoUps9_VB8QXJkRvZTCC5R25IlMsskOY9EWIE&s=10"
        ],
        [
            "id" => 3,
            "nom" => "Lina Bennis",
            "specialite" => "Cardio",
            "email" => "",
            "telephone" => "06 33 44 55 66",
            "cours_semaine" => 7,
            "statut" => "Actif",
            "photo" => "https://img.magnific.com/free-photo/pilates-instructor-gym_1303-23274.jpg?semt=ais_hybrid&w=740&q=80"
        ]
    ];
}

if (!isset($_SESSION["coach_next_id"])) {
    $_SESSION["coach_next_id"] = 4;
}

$message = "";
$erreur = "";
$coach_a_modifier = null;

if (isset($_GET["supprimer"])) {
    $id_suppr = (int) $_GET["supprimer"];
    $_SESSION["coachs"] = array_values(array_filter($_SESSION["coachs"], function ($c) use ($id_suppr) {
        return (int) $c["id"] !== $id_suppr;
    }));
    $message = "Le coach a bien été supprimé.";
}

if (isset($_GET["modifier"])) {
    $id_modif = (int) $_GET["modifier"];
    foreach ($_SESSION["coachs"] as $c) {
        if ((int) $c["id"] === $id_modif) {
            $coach_a_modifier = $c;
            break;
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "ajouter";
    $nom = trim($_POST["nom"] ?? "");
    $specialite = trim($_POST["specialite"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $telephone = trim($_POST["telephone"] ?? "");

    if ($nom === "" || $telephone === "") {
        $erreur = "Veuillez saisir au moins le nom et le numéro de téléphone.";
    } else {
        if ($action === "modifier" && isset($_POST["id"])) {
            $id_cible = (int) $_POST["id"];
            foreach ($_SESSION["coachs"] as &$c) {
                if ((int) $c["id"] === $id_cible) {
                    $c["nom"] = $nom;
                    if ($specialite !== "") {
                        $c["specialite"] = $specialite;
                    }
                    $c["email"] = $email;
                    $c["telephone"] = $telephone;
                    break;
                }
            }
            unset($c);
            $message = "Les informations du coach ont été mises à jour.";
        } else {
            $_SESSION["coachs"][] = [
                "id" => $_SESSION["coach_next_id"]++,
                "nom" => $nom,
                "specialite" => $specialite !== "" ? $specialite : "Fitness",
                "email" => $email,
                "telephone" => $telephone,
                "cours_semaine" => 0,
                "statut" => "Actif",
                "photo" => "https://t3.ftcdn.net/jpg/03/08/07/96/360_F_308079697_UXkNJ0QjQcf7PCL9HXmlV9Am75kB9ddT.jpg"
            ];
            $message = "Le coach a bien été enregistré.";
        }
    }
}

$total_coachs = count($_SESSION["coachs"]);
$actifs_coachs = count(array_filter($_SESSION["coachs"], function ($c) {
    return ($c["statut"] ?? "Actif") === "Actif";
}));

$specialites_uniques = [];
foreach ($_SESSION["coachs"] as $c) {
    $sp = trim($c["specialite"] ?? "");
    if ($sp !== "") {
        $specialites_uniques[mb_strtolower($sp)] = true;
    }
}
$total_specialites = count($specialites_uniques);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FitZone - Coachs</title>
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
                <li><a href="membres.php">Membres</a></li>
                <li><a href="abonnements.php">Abonnements</a></li>
                <li><a href="paiements.php">Paiements</a></li>
                <li><a href="cours.php">Cours</a></li>
                <li><a href="coachs.php" class="active">Coachs</a></li>
            </ul>
            <p><a href="logout.php">Déconnexion</a></p>
        </nav>

        <div>
            <p>FITZONE</p>
            <p>Dépasse tes limites, atteins tes objectifs</p>
        </div>
    </aside>

    <main>
        <h1>Gestion des coachs</h1>
        <p>Retrouvez les entraîneurs de FitZone</p>

        <section>
            <div>
                <strong><?php echo htmlspecialchars((string) $total_coachs); ?></strong>
                <span>Total</span>
            </div>
            <div>
                <strong><?php echo htmlspecialchars((string) $actifs_coachs); ?></strong>
                <span>Actifs</span>
            </div>
            <div>
                <strong><?php echo htmlspecialchars((string) $total_specialites); ?></strong>
                <span>Spécialités</span>
            </div>
        </section>

        <section class="cartes">
            <h2>Liste des coachs</h2>

            <?php if (empty($_SESSION["coachs"])): ?>
                <p>Aucun coach enregistré pour le moment.</p>
            <?php else: ?>
                <?php foreach ($_SESSION["coachs"] as $coach): ?>
                    <article>
                        <img
                            src="<?php echo htmlspecialchars($coach["photo"]); ?>"
                            alt="Photo du coach <?php echo htmlspecialchars($coach["nom"]); ?>"
                        >
                        <h3><?php echo htmlspecialchars($coach["nom"]); ?></h3>
                        <p><strong><?php echo htmlspecialchars(strtoupper($coach["specialite"])); ?></strong></p>
                        <p><small><?php echo htmlspecialchars($coach["telephone"]); ?></small></p>
                        <?php if (!empty($coach["email"])): ?>
                            <p><small><?php echo htmlspecialchars($coach["email"]); ?></small></p>
                        <?php endif; ?>
                        <p><strong><?php echo htmlspecialchars((string) $coach["cours_semaine"]); ?> cours cette semaine</strong></p>
                        <div>
                            <a href="coachs.php?modifier=<?php echo (int) $coach["id"]; ?>">Modifier</a>
                            <a href="coachs.php?supprimer=<?php echo (int) $coach["id"]; ?>">Supprimer</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="ajouter-coach">
            <h2><?php echo $coach_a_modifier ? "Modifier un coach" : "Ajouter un coach"; ?></h2>

            <?php if ($erreur !== ""): ?>
                <p><strong><?php echo htmlspecialchars($erreur); ?></strong></p>
            <?php endif; ?>

            <?php if ($message !== ""): ?>
                <p><strong><?php echo htmlspecialchars($message); ?></strong></p>
            <?php endif; ?>

            <form action="coachs.php" method="post">
                <?php if ($coach_a_modifier): ?>
                    <input type="hidden" name="action" value="modifier">
                    <input type="hidden" name="id" value="<?php echo (int) $coach_a_modifier["id"]; ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="ajouter">
                <?php endif; ?>

                <p>
                    <label for="nom">Nom</label>
                    <input
                        type="text"
                        name="nom"
                        id="nom"
                        placeholder="Saisir..."
                        value="<?php echo htmlspecialchars($coach_a_modifier["nom"] ?? ""); ?>"
                        required
                    >
                </p>

                <p>
                    <label for="email">Adresse email</label>
                    <input
                        type="email"
                        name="email"
                        id="email"
                        placeholder="Saisir..."
                        value="<?php echo htmlspecialchars($coach_a_modifier["email"] ?? ""); ?>"
                    >
                </p>

                <p>
                    <label for="telephone">Téléphone</label>
                    <input
                        type="tel"
                        name="telephone"
                        id="telephone"
                        placeholder="Saisir..."
                        value="<?php echo htmlspecialchars($coach_a_modifier["telephone"] ?? ""); ?>"
                        required
                    >
                </p>

                <?php if ($coach_a_modifier): ?>
                    <p>
                        <label for="specialite">Spécialité</label>
                        <input
                            type="text"
                            name="specialite"
                            id="specialite"
                            value="<?php echo htmlspecialchars($coach_a_modifier["specialite"]); ?>"
                        >
                    </p>
                <?php endif; ?>

                <button type="submit">Enregistrer</button>
                <?php if ($coach_a_modifier): ?>
                    <a href="coachs.php">Annuler</a>
                <?php endif; ?>
            </form>
        </section>
    </main>
</body>
</html>