<?php
declare(strict_types=1);

// Formule encadrée en orange (accueil et tarifs)
const OFFRE_MISE_EN_AVANT = 'Trimestriel';

const JOURS_FR = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

/** Échappe un texte avant de l'afficher en HTML (protection XSS). */
function e(?string $valeur): string
{
    return htmlspecialchars($valeur ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 25.00 => "25 €" ; 21.666 => "21,67 €". */
function format_prix(string|int|float $prix): string
{
    $prix = (float) $prix;
    $decimales = ($prix == floor($prix)) ? 0 : 2;
    return number_format($prix, $decimales, ',', ' ') . ' €';
}

/** Prix ramené au mois : 65 € pour 90 jours => "21,67 € / mois". */
function prix_par_mois(string|int|float $prix, int $duree_jours): string
{
    $mois = max($duree_jours / 30, 1);
    return number_format((float) $prix / $mois, 2, ',', ' ') . ' € / mois';
}

/** "2026-12-08" => "Mardi 08/12". */
function format_date_fr(string $date): string
{
    $d = new DateTimeImmutable($date);
    return JOURS_FR[(int) $d->format('N')] . ' ' . $d->format('d/m');
}

/** "09:00:00" => "09:00". */
function format_heure(string $heure): string
{
    return substr($heure, 0, 5);
}

/** "Musculation" => "musculation" (pour les classes CSS et les filtres JS). */
function slug(string $texte): string
{
    $texte = strtr(strtolower(trim($texte)), [
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c',
    ]);
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', $texte), '-');
}

/** Chemin d'une image si le fichier existe, sinon image de remplacement. */
function chemin_image(?string $chemin): string
{
    if ($chemin !== null && $chemin !== '' && !str_contains($chemin, '..')
        && is_file(__DIR__ . '/../' . $chemin)) {
        return $chemin;
    }
    return 'images/placeholder.svg';
}

function est_connecte(): bool
{
    return !empty($_SESSION['connecte']);
}

/**
 * Économie réalisée avec une formule par rapport à la formule de référence
 * (la plus courte, en général le Mensuel) achetée plusieurs fois sur la même durée.
 * Exemple : 25 € x 3 mois = 75 € ; le Trimestriel coûte 65 € => 10 € d'économie.
 */
function economie_vs_reference(array $offre, array $reference): float
{
    $prix_par_jour = (float) $reference['prix'] / (int) $reference['duree_jours'];
    $prix_equivalent = $prix_par_jour * (int) $offre['duree_jours'];
    return max($prix_equivalent - (float) $offre['prix'], 0.0);
}

/* ---------- Session, sécurité des formulaires, messages ---------- */

/** Démarre la session si elle ne l'est pas déjà. */
function demarrer_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/** Identifiant du membre connecté (null pour un visiteur ou un administrateur). */
function membre_connecte_id(): ?int
{
    return isset($_SESSION['membre_id']) ? (int) $_SESSION['membre_id'] : null;
}

/** Jeton secret, propre à la session, à glisser dans chaque formulaire POST. */
function jeton_csrf(): string
{
    demarrer_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Vérifie que le jeton reçu est bien celui de la session (protection CSRF). */
function csrf_valide(?string $jeton): bool
{
    demarrer_session();
    return $jeton !== null && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $jeton);
}

/** Mémorise un message pour la prochaine page affichée (type : succes ou erreur). */
function definir_flash(string $type, string $texte): void
{
    demarrer_session();
    $_SESSION['flash'] = ['type' => $type, 'texte' => $texte];
}

/** Lit puis efface le message mémorisé. */
function lire_flash(): ?array
{
    demarrer_session();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/** "2026-12-07" => objet date, ou null si le texte n'est pas une vraie date. */
function date_valide(string $texte): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
    return ($date !== false && $date->format('Y-m-d') === $texte) ? $date : null;
}

/** Lundi de la semaine qui contient la date donnée. */
function lundi_de(DateTimeImmutable $date): DateTimeImmutable
{
    return $date->modify('monday this week');
}

/* ---------- Administration ---------- */

/** Le visiteur connecté est-il un administrateur ? */
function est_admin(): bool
{
    return est_connecte() && ($_SESSION['role'] ?? '') === 'admin';
}

/** Redirige vers une adresse et arrête le script. */
function rediriger(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** À placer tout en haut d'une page admin : renvoie vers la connexion si on n'est pas administrateur. */
function exiger_admin(): void
{
    demarrer_session();
    if (!est_admin()) {
        definir_flash('erreur', 'Cette page est réservée aux administrateurs.');
        rediriger('connexion.php');
    }
}
