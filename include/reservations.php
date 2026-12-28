<?php
declare(strict_types=1);

/*
 * Règles de réservation. Chaque fonction retourne [succès, message].
 * Les messages sont affichés tels quels à l'utilisateur.
 */

/**
 * Réserve une place. Règles vérifiées dans l'ordre :
 * cours existant, pas déjà passé, abonnement actif le jour du cours,
 * pas déjà réservé, pas complet. Puis INSERT dans reservation.
 *
 * @return array{0: bool, 1: string}
 */
function reserver_cours(PDO $pdo, int $membre_id, int $cours_id): array
{
    $pdo->beginTransaction();

    try {
        // FOR UPDATE bloque la ligne du cours jusqu'à la fin de la transaction :
        // deux membres ne peuvent pas prendre la dernière place en même temps.
        $requete = $pdo->prepare(
            'SELECT id, nom, date_cours, places_max,
                    (TIMESTAMP(date_cours, heure) <= NOW()) AS passe
               FROM cours
              WHERE id = :cours
                FOR UPDATE'
        );
        $requete->execute([':cours' => $cours_id]);
        $cours = $requete->fetch();

        if ($cours === false) {
            $pdo->rollBack();
            return [false, "Ce cours n'existe pas."];
        }
        if ((int) $cours['passe'] === 1) {
            $pdo->rollBack();
            return [false, 'Ce cours est déjà passé.'];
        }

        // Abonnement actif le jour du cours
        $requete = $pdo->prepare(
            "SELECT COUNT(*) FROM abonnement
              WHERE membre_id = :membre AND statut = 'actif'
                AND date_debut <= :jour_debut AND date_fin >= :jour_fin"
        );
        $requete->execute([
            ':membre'     => $membre_id,
            ':jour_debut' => $cours['date_cours'],
            ':jour_fin'   => $cours['date_cours'],
        ]);
        if ((int) $requete->fetchColumn() === 0) {
            $pdo->rollBack();
            return [false, 'Il te faut un abonnement actif le jour du cours pour réserver. Consulte nos tarifs.'];
        }

        // Déjà réservé ?
        $requete = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE cours_id = :cours AND membre_id = :membre');
        $requete->execute([':cours' => $cours_id, ':membre' => $membre_id]);
        if ((int) $requete->fetchColumn() > 0) {
            $pdo->rollBack();
            return [false, 'Tu as déjà réservé ce cours.'];
        }

        // Complet ?
        $requete = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE cours_id = :cours');
        $requete->execute([':cours' => $cours_id]);
        if ((int) $requete->fetchColumn() >= (int) $cours['places_max']) {
            $pdo->rollBack();
            return [false, 'Ce cours est complet.'];
        }

        // Tout est bon : on écrit dans la base
        $requete = $pdo->prepare('INSERT INTO reservation (cours_id, membre_id) VALUES (:cours, :membre)');
        $requete->execute([':cours' => $cours_id, ':membre' => $membre_id]);

        $pdo->commit();
        return [true, 'Réservation confirmée : ' . $cours['nom'] . ' du ' . format_date_fr($cours['date_cours']) . '.'];
    } catch (Throwable $erreur) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erreur;
    }
}

/**
 * Annule une réservation du membre, si le cours n'a pas encore commencé.
 * La condition r.membre_id = :membre empêche d'annuler la réservation d'un autre.
 *
 * @return array{0: bool, 1: string}
 */
function annuler_reservation(PDO $pdo, int $membre_id, int $reservation_id): array
{
    $requete = $pdo->prepare(
        'DELETE r FROM reservation r
           JOIN cours c ON c.id = r.cours_id
          WHERE r.id = :reservation
            AND r.membre_id = :membre
            AND TIMESTAMP(c.date_cours, c.heure) > NOW()'
    );
    $requete->execute([':reservation' => $reservation_id, ':membre' => $membre_id]);

    return $requete->rowCount() === 1
        ? [true, 'Réservation annulée.']
        : [false, "Impossible d'annuler cette réservation."];
}
