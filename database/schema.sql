-- =====================================================================
--  FITZONE - Base de donnees
--  MySQL 8 / MariaDB 10.4  -  InnoDB  -  utf8mb4
--
--  8 tables. Une colonne = une information qui apparait dans les pages.
--  Les cles, contraintes et index sont conserves : ils empechent les
--  donnees incoherentes d'entrer dans la base.
--
--  Import : phpMyAdmin > Importer > choisir ce fichier.
-- =====================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS fitzone
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE fitzone;


-- =====================================================================
--  1. MEMBRE                                      (page Membres)
-- =====================================================================
CREATE TABLE IF NOT EXISTS membre (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom              VARCHAR(80)  NOT NULL,
  email            VARCHAR(180) DEFAULT NULL,
  telephone        VARCHAR(25)  DEFAULT NULL,
  date_inscription DATE         NOT NULL,
  statut           ENUM('actif','inactif') NOT NULL DEFAULT 'actif',
  PRIMARY KEY (id),
  -- Deux membres ne peuvent pas partager une adresse e-mail.
  -- MySQL autorise plusieurs NULL : un membre sans e-mail reste possible.
  UNIQUE KEY uq_membre_email (email),
  -- Le champ de recherche de la page Membres cherche par nom.
  KEY idx_membre_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  2. TYPE_ABONNEMENT                 (page Abonnements, haut de page)
-- =====================================================================
CREATE TABLE IF NOT EXISTS type_abonnement (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom         VARCHAR(80)  NOT NULL,
  duree_jours SMALLINT UNSIGNED NOT NULL,
  prix        DECIMAL(8,2) NOT NULL,          -- en euros
  PRIMARY KEY (id),
  UNIQUE KEY uq_type_nom (nom),
  -- Une duree nulle ou un prix negatif n'ont pas de sens.
  CONSTRAINT ck_type_duree CHECK (duree_jours > 0),
  CONSTRAINT ck_type_prix  CHECK (prix >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  3. ABONNEMENT                       (page Abonnements, bas de page)
-- =====================================================================
CREATE TABLE IF NOT EXISTS abonnement (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  membre_id  INT UNSIGNED NOT NULL,
  type_id    INT UNSIGNED NOT NULL,
  date_debut DATE         NOT NULL,
  date_fin   DATE         NOT NULL,  -- date_debut + duree_jours du type
  statut     ENUM('actif','expire','resilie') NOT NULL DEFAULT 'actif',
  PRIMARY KEY (id),
  KEY idx_abo_membre (membre_id),
  KEY idx_abo_type (type_id),
  -- Le dashboard liste les abonnements qui expirent bientot : index sur la date.
  KEY idx_abo_fin (date_fin),
  -- Supprimer un membre supprime ses abonnements.
  CONSTRAINT fk_abo_membre FOREIGN KEY (membre_id) REFERENCES membre (id)
    ON DELETE CASCADE,
  -- Un type encore utilise ne peut pas etre supprime : RESTRICT bloque,
  -- sinon des abonnements pointeraient vers un type disparu.
  CONSTRAINT fk_abo_type FOREIGN KEY (type_id) REFERENCES type_abonnement (id)
    ON DELETE RESTRICT,
  CONSTRAINT ck_abo_dates CHECK (date_fin >= date_debut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  4. PAIEMENT                                   (page Paiements)
-- =====================================================================
CREATE TABLE IF NOT EXISTS paiement (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  membre_id     INT UNSIGNED NOT NULL,
  abonnement_id INT UNSIGNED DEFAULT NULL,  -- NULL si paiement hors abonnement
  montant       DECIMAL(8,2) NOT NULL,
  date_paiement DATE         NOT NULL,
  mode          ENUM('especes','carte','virement') NOT NULL,
  PRIMARY KEY (id),
  KEY idx_paiement_membre (membre_id),
  KEY idx_paiement_abonnement (abonnement_id),
  -- Le total du mois filtre sur la date : index utile des que la table grossit.
  KEY idx_paiement_date (date_paiement),
  CONSTRAINT fk_paiement_membre FOREIGN KEY (membre_id) REFERENCES membre (id)
    ON DELETE CASCADE,
  -- L'ecriture comptable survit a la suppression de l'abonnement.
  CONSTRAINT fk_paiement_abonnement FOREIGN KEY (abonnement_id) REFERENCES abonnement (id)
    ON DELETE SET NULL,
  CONSTRAINT ck_paiement_montant CHECK (montant >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  5. COACH                                         (page Coachs)
-- =====================================================================
CREATE TABLE IF NOT EXISTS coach (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom        VARCHAR(80)  NOT NULL,
  specialite VARCHAR(80)  DEFAULT NULL,
  telephone  VARCHAR(25)  DEFAULT NULL,
  photo_url  VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  6. COURS                                          (page Cours)
--  Une ligne = une seance datee, comme dans le tableau de la page.
-- =====================================================================
CREATE TABLE IF NOT EXISTS cours (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom        VARCHAR(80)  NOT NULL,          -- Yoga, Cardio, Musculation
  coach_id   INT UNSIGNED DEFAULT NULL,
  date_cours DATE         NOT NULL,
  heure      TIME         NOT NULL,
  places_max SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_cours_coach (coach_id),
  -- Le planning trie par date puis par heure.
  KEY idx_cours_date (date_cours, heure),
  -- Le cours reste au planning si le coach part : il suffit de le reaffecter.
  CONSTRAINT fk_cours_coach FOREIGN KEY (coach_id) REFERENCES coach (id)
    ON DELETE SET NULL,
  CONSTRAINT ck_cours_places CHECK (places_max > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  7. RESERVATION          (places occupees et "Mes reservations")
--  Table de liaison entre membre et cours.
--  Le "8/15" = COUNT sur cette table / cours.places_max
--  Annuler une reservation = supprimer la ligne.
-- =====================================================================
CREATE TABLE IF NOT EXISTS reservation (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cours_id         INT UNSIGNED NOT NULL,
  membre_id        INT UNSIGNED NOT NULL,
  date_reservation DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- Un membre ne reserve qu'une place par cours : c'est la contrainte
  -- qui empeche de compter deux fois la meme personne.
  UNIQUE KEY uq_reservation (cours_id, membre_id),
  KEY idx_reservation_membre (membre_id),
  CONSTRAINT fk_reservation_cours FOREIGN KEY (cours_id) REFERENCES cours (id)
    ON DELETE CASCADE,
  CONSTRAINT fk_reservation_membre FOREIGN KEY (membre_id) REFERENCES membre (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  8. UTILISATEUR                               (page Connexion)
--  Comptes qui se connectent : administrateurs et membres.
-- =====================================================================
CREATE TABLE IF NOT EXISTS utilisateur (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email             VARCHAR(180) NOT NULL,
  mot_de_passe_hash VARCHAR(255) NOT NULL,  -- password_hash() PHP, jamais en clair
  role              ENUM('admin','membre') NOT NULL DEFAULT 'membre',
  membre_id         INT UNSIGNED DEFAULT NULL,  -- rempli pour un compte membre
  PRIMARY KEY (id),
  UNIQUE KEY uq_utilisateur_email (email),
  -- Un membre n'a qu'un seul compte.
  UNIQUE KEY uq_utilisateur_membre (membre_id),
  CONSTRAINT fk_utilisateur_membre FOREIGN KEY (membre_id) REFERENCES membre (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
--  Les trois formules vendues : sans elles, aucun abonnement possible.
--  Prix en euros, repris des pages Tarifs et Abonnements.
-- =====================================================================
INSERT INTO type_abonnement (nom, duree_jours, prix) VALUES
  ('Mensuel',      30,  25.00),
  ('Trimestriel',  90,  65.00),
  ('Annuel',      365, 220.00)
ON DUPLICATE KEY UPDATE duree_jours = VALUES(duree_jours), prix = VALUES(prix);
