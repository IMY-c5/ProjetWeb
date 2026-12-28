<?php
declare(strict_types=1);

/*
 * Retour depuis Stripe.
 *
 * Règle d'or : on ne croit jamais le navigateur. Revenir sur cette adresse
 * ne prouve rien — n'importe qui peut la taper. On redemande donc à Stripe,
 * depuis le serveur, l'état réel de la session de paiement. L'abonnement
 * n'est écrit que si Stripe répond que la somme a bien été encaissée.
 *
 * Deuxième garde-fou : la colonne paiement.reference_externe est UNIQUE.
 * Si la personne recharge cette page, la base refuse un second
 * enregistrement et on se contente de réafficher le reçu existant.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';
require_once __DIR__ . '/include/stripe.php';

demarrer_session();

if (!est_connecte()) {
    definir_flash('erreur', 'Connecte-toi pour consulter ton paiement.');
    rediriger('connexion.php');
}

$membre_id = membre_connecte_id();
if ($membre_id === null) {
    rediriger('paiements.php');
}

$session_id = (string) ($_GET['session_id'] ?? '');
if ($session_id === '' || !str_starts_with($session_id, 'cs_')) {
    definir_flash('erreur', 'Paiement introuvable.');
    rediriger('tarifs.php');
}

try {
    $pdo = connexion_bdd();

    // ---------- Ce paiement a-t-il déjà été enregistré ? ----------
    $requete = $pdo->prepare('SELECT id FROM paiement WHERE reference_externe = :reference');
    $requete->execute([':reference' => $session_id]);
    $deja = $requete->fetchColumn();

    if ($deja !== false) {
        rediriger('souscrire.php?recu=' . (int) $deja);
    }

    // ---------- Demander à Stripe ce qui s'est réellement passé ----------
    $session = stripe_lire_session($session_id);

    if (($session['payment_status'] ?? '') !== 'paid') {
        definir_flash('erreur', "Le paiement n'a pas abouti. Ton abonnement n'a pas été modifié.");
        rediriger('tarifs.php');
    }

    // Les métadonnées sont celles que nous avions jointes à la création.
    $metadonnees = $session['metadata'] ?? [];
    $type_id     = (int) ($metadonnees['type_id'] ?? 0);
    $date_debut  = (string) ($metadonnees['date_debut'] ?? '');
    $date_fin    = (string) ($metadonnees['date_fin'] ?? '');

    // Le membre de la session de paiement doit être celui qui est connecté :
    // sinon quelqu'un pourrait s'attribuer le paiement d'un autre.
    if ((int) ($metadonnees['membre_id'] ?? 0) !== $membre_id) {
        definir_flash('erreur', 'Ce paiement ne correspond pas à ton compte.');
        rediriger('tarifs.php');
    }

    if ($type_id === 0 || date_valide($date_debut) === null || date_valide($date_fin) === null) {
        throw new RuntimeException('Métadonnées de session incomplètes : ' . $session_id);
    }

    // Le montant encaissé est celui que Stripe confirme, en centimes.
    $montant = ((int) ($session['amount_total'] ?? 0)) / 100;

    // ---------- Écriture : le contrat puis l'encaissement ----------
    $pdo->beginTransaction();
    try {
        $requete = $pdo->prepare(
            "INSERT INTO abonnement (membre_id, type_id, date_debut, date_fin, statut)
             VALUES (:membre, :type, :debut, :fin, 'actif')"
        );
        $requete->execute([
            ':membre' => $membre_id,
            ':type'   => $type_id,
            ':debut'  => $date_debut,
            ':fin'    => $date_fin,
        ]);
        $abonnement_id = (int) $pdo->lastInsertId();

        $requete = $pdo->prepare(
            "INSERT INTO paiement (membre_id, abonnement_id, montant, date_paiement, mode, reference_externe)
             VALUES (:membre, :abonnement, :montant, CURDATE(), 'carte', :reference)"
        );
        $requete->execute([
            ':membre'     => $membre_id,
            ':abonnement' => $abonnement_id,
            ':montant'    => $montant,
            ':reference'  => $session_id,
        ]);
        $paiement_id = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (PDOException $erreur) {
        $pdo->rollBack();

        // 1062 : la référence existe déjà. Deux onglets ont fait l'appel en
        // même temps ; le premier a gagné, on affiche simplement son reçu.
        if ((int) ($erreur->errorInfo[1] ?? 0) === 1062) {
            $requete = $pdo->prepare('SELECT id FROM paiement WHERE reference_externe = :reference');
            $requete->execute([':reference' => $session_id]);
            rediriger('souscrire.php?recu=' . (int) $requete->fetchColumn());
        }
        throw $erreur;
    }

    definir_flash('succes', 'Paiement confirmé par Stripe. Ton abonnement est actif.');
    rediriger('souscrire.php?recu=' . $paiement_id);
} catch (Throwable $erreur) {
    error_log('FITZONE retour Stripe : ' . $erreur->getMessage());
    definir_flash(
        'erreur',
        "Le paiement a peut-être abouti, mais nous n'avons pas pu l'enregistrer. Contacte l'accueil avant de réessayer."
    );
    rediriger('tarifs.php');
}
