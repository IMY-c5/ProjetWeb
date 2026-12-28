<?php
declare(strict_types=1);

/*
 * Gestion des cours (administration) : validation et écriture dans la table cours.
 * Les fonctions de validation ne font que lire ; seules creer / modifier / supprimer écrivent.
 */

const TYPES_COURS = ['Yoga', 'Cardio', 'Musculation'];
const PLACES_MAX_AUTORISEES = 200;
const OUVERTURE = '06:00';

/** Heure de fermeture : dimanche 12h, les autres jours 21h (comme les horaires du pied de page). */
function heure_fermeture(DateTimeImmutable $date): string
{
    return $date->format('N') === '7' ? '12:00' : '21:00';
}

/** Le cours existe-t-il ? */
function cours_existe(PDO $pdo, int $cours_id): bool
{
    $requete = $pdo->prepare('SELECT COUNT(*) FROM cours WHERE id = :id');
    $requete->execute([':id' => $cours_id]);
    return (int) $requete->fetchColumn() > 0;
}

/**
 * Valide les champs du formulaire. $cours_id vaut null pour une création.
 * Retourne [erreurs par champ, données nettoyées prêtes à écrire en base].
 *
 * @return array{0: array<string, string>, 1: array<string, mixed>}
 */
function valider_saisie_cours(PDO $pdo, array $saisie, ?int $cours_id = null): array
{
    $erreurs = [];

    // Type de cours : liste fermée
    $nom = trim((string) ($saisie['nom'] ?? ''));
    if (!in_array($nom, TYPES_COURS, true)) {
        $erreurs['nom'] = 'Choisis un type de cours dans la liste.';
    }

    // Coach : facultatif, mais s'il est donné il doit exister
    $coach_id = null;
    $brut = trim((string) ($saisie['coach_id'] ?? ''));
    if ($brut !== '') {
        $existe = false;
        if (ctype_digit($brut)) {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM coach WHERE id = :id');
            $requete->execute([':id' => (int) $brut]);
            $existe = (int) $requete->fetchColumn() > 0;
        }
        if ($existe) {
            $coach_id = (int) $brut;
        } else {
            $erreurs['coach_id'] = 'Ce coach n\'existe pas.';
        }
    }

    // Date : vraie date ; pas dans le passé pour une création
    $date = date_valide(trim((string) ($saisie['date_cours'] ?? '')));
    if ($date === null) {
        $erreurs['date_cours'] = 'Date invalide.';
    } elseif ($cours_id === null && $date < new DateTimeImmutable('today')) {
        $erreurs['date_cours'] = 'La date ne peut pas être dans le passé.';
    }

    // Heure : HH:MM, pendant les heures d'ouverture
    $heure = trim((string) ($saisie['heure_cours'] ?? ''));
    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $heure) === 1) {
        $heure = substr($heure, 0, 5);
        if ($date !== null) {
            $fermeture = heure_fermeture($date);
            if ($heure < OUVERTURE || $heure >= $fermeture) {
                $erreurs['heure_cours'] = 'La salle est ouverte de ' . OUVERTURE . ' à ' . $fermeture . ' ce jour-là.';
            }
        }
    } else {
        $erreurs['heure_cours'] = 'Heure invalide.';
        $heure = '';
    }

    // Places : entier entre 1 et 200, jamais sous le nombre de réservations existantes
    $places = 0;
    $brut = trim((string) ($saisie['places_max'] ?? ''));
    if (ctype_digit($brut) && (int) $brut >= 1 && (int) $brut <= PLACES_MAX_AUTORISEES) {
        $places = (int) $brut;
        if ($cours_id !== null) {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE cours_id = :id');
            $requete->execute([':id' => $cours_id]);
            $inscrits = (int) $requete->fetchColumn();
            if ($places < $inscrits) {
                $erreurs['places_max'] = 'Ce cours a déjà ' . $inscrits . ' réservations : impossible de descendre sous ce nombre.';
            }
        }
    } else {
        $erreurs['places_max'] = 'Entre 1 et ' . PLACES_MAX_AUTORISEES . ' places.';
    }

    // Un coach ne peut pas avoir deux cours au même moment
    if ($coach_id !== null && $date !== null && !isset($erreurs['heure_cours'], $erreurs['coach_id'])) {
        $requete = $pdo->prepare(
            'SELECT COUNT(*) FROM cours
              WHERE coach_id = :coach AND date_cours = :jour AND heure = :heure AND id <> :id'
        );
        $requete->execute([
            ':coach' => $coach_id,
            ':jour'  => $date->format('Y-m-d'),
            ':heure' => $heure,
            ':id'    => $cours_id ?? 0,
        ]);
        if ((int) $requete->fetchColumn() > 0) {
            $erreurs['coach_id'] = 'Ce coach a déjà un cours à cette date et à cette heure.';
        }
    }

    return [$erreurs, [
        'nom'        => $nom,
        'coach_id'   => $coach_id,
        'date_cours' => $date?->format('Y-m-d') ?? '',
        'heure'      => $heure,
        'places_max' => $places,
    ]];
}

function creer_cours(PDO $pdo, array $donnees): void
{
    $requete = $pdo->prepare(
        'INSERT INTO cours (nom, coach_id, date_cours, heure, places_max)
         VALUES (:nom, :coach, :jour, :heure, :places)'
    );
    $requete->execute([
        ':nom'    => $donnees['nom'],
        ':coach'  => $donnees['coach_id'],
        ':jour'   => $donnees['date_cours'],
        ':heure'  => $donnees['heure'],
        ':places' => $donnees['places_max'],
    ]);
}

function modifier_cours(PDO $pdo, int $cours_id, array $donnees): void
{
    $requete = $pdo->prepare(
        'UPDATE cours
            SET nom = :nom, coach_id = :coach, date_cours = :jour, heure = :heure, places_max = :places
          WHERE id = :id'
    );
    $requete->execute([
        ':nom'    => $donnees['nom'],
        ':coach'  => $donnees['coach_id'],
        ':jour'   => $donnees['date_cours'],
        ':heure'  => $donnees['heure'],
        ':places' => $donnees['places_max'],
        ':id'     => $cours_id,
    ]);
}

/**
 * Supprime un cours. S'il a des réservations, elles disparaissent aussi (ON DELETE CASCADE) :
 * il faut donc une confirmation explicite ($confirme), donnée par la boîte de dialogue JavaScript.
 *
 * @return array{0: bool, 1: string}
 */
function supprimer_cours(PDO $pdo, int $cours_id, bool $confirme): array
{
    $requete = $pdo->prepare('SELECT COUNT(r.id) AS inscrits FROM cours c LEFT JOIN reservation r ON r.cours_id = c.id WHERE c.id = :id GROUP BY c.id');
    $requete->execute([':id' => $cours_id]);
    $ligne = $requete->fetch();

    if ($ligne === false) {
        return [false, "Ce cours n'existe pas."];
    }
    $inscrits = (int) $ligne['inscrits'];
    if ($inscrits > 0 && !$confirme) {
        return [false, 'Ce cours a ' . $inscrits . ' réservation(s) : confirme la suppression pour les effacer aussi.'];
    }

    $requete = $pdo->prepare('DELETE FROM cours WHERE id = :id');
    $requete->execute([':id' => $cours_id]);

    return [true, 'Cours supprimé' . ($inscrits > 0 ? ' (avec ses ' . $inscrits . ' réservations).' : '.')];
}
