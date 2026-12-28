-- =====================================================================
--  FITZONE - Jeu de donnees de test
--
--  A executer APRES schema.sql.
--
--  Toutes les dates sont relatives a CURDATE() : le jeu reste coherent
--  quel que soit le jour ou vous l'executez. Le jour de la soutenance,
--  il y aura donc toujours des abonnements qui expirent bientot, des
--  cours a venir et des paiements dans le mois en cours.
--
--  Contenu :
--    3 types d'abonnement        30 membres
--    3 coachs                    37 abonnements (actifs, expires, resilies)
--    19 cours (passes et a venir)  39 paiements
--    147 reservations            5 comptes utilisateurs
--
--  Les cas limites sont signales par un commentaire CAS LIMITE.
--  Les cas d'erreur attendus sont en fin de fichier, commentes.
-- =====================================================================

USE fitzone;

-- Vider les tables avant de recharger, pour pouvoir relancer ce fichier
-- autant de fois qu'on veut.
--
-- DELETE et non TRUNCATE : MySQL et MariaDB refusent de tronquer une
-- table citee par une cle etrangere (erreur 1701), meme en desactivant
-- les verifications. L'ordre suit les dependances, les tables filles
-- d'abord : une ligne n'est jamais supprimee alors qu'une autre la
-- reference encore.
DELETE FROM reservation;
DELETE FROM paiement;
DELETE FROM utilisateur;
DELETE FROM abonnement;
DELETE FROM cours;
DELETE FROM membre;
DELETE FROM coach;
DELETE FROM type_abonnement;

-- Repartir des numeros 1 : sans cela, les id continueraient de monter
-- a chaque rechargement.
ALTER TABLE reservation     AUTO_INCREMENT = 1;
ALTER TABLE paiement        AUTO_INCREMENT = 1;
ALTER TABLE utilisateur     AUTO_INCREMENT = 1;
ALTER TABLE abonnement      AUTO_INCREMENT = 1;
ALTER TABLE cours           AUTO_INCREMENT = 1;
ALTER TABLE membre          AUTO_INCREMENT = 1;
ALTER TABLE coach           AUTO_INCREMENT = 1;
ALTER TABLE type_abonnement AUTO_INCREMENT = 1;


-- ---------------------------------------------------------------------
--  1. Types d'abonnement  (prix des pages Tarifs et Abonnements)
-- ---------------------------------------------------------------------
INSERT INTO type_abonnement (id, nom, duree_jours, prix) VALUES
  (1, 'Mensuel',      30,  25.00),
  (2, 'Trimestriel',  90,  65.00),
  (3, 'Annuel',      365, 220.00);


-- ---------------------------------------------------------------------
--  2. Coachs
-- ---------------------------------------------------------------------
INSERT INTO coach (id, nom, specialite, telephone, photo_url) VALUES
  (1, 'Sara Alami',   'Yoga',        '0711228866', 'images/coach-sara.jpg'),
  (2, 'Karim Idrissi','Musculation', '0719900866', 'images/coach-karim.jpg'),
  (3, 'Lina Bennis',  'Cardio',      '0711220044', 'images/coach-lina.jpg');


-- ---------------------------------------------------------------------
--  3. Membres
--  CAS LIMITE : les membres 29 et 30 n'ont pas d'e-mail. La contrainte
--  UNIQUE sur membre.email l'autorise, MySQL acceptant plusieurs NULL.
--  CAS LIMITE : les membres 27 et 28 sont inactifs (ils ont quitte la salle).
-- ---------------------------------------------------------------------
INSERT INTO membre (id, nom, email, telephone, date_inscription, statut) VALUES
  (1, 'Ali Benali', 'ali@mail.com', '0629514002', DATE_SUB(CURDATE(), INTERVAL 32 DAY), 'actif'),
  (2, 'Sara Mansouri', 'sara@mail.com', '0616175954', DATE_SUB(CURDATE(), INTERVAL 184 DAY), 'actif'),
  (3, 'Omar Karimi', 'omar@mail.com', '0622483452', DATE_SUB(CURDATE(), INTERVAL 152 DAY), 'actif'),
  (4, 'Lina Tazi', 'lina@mail.com', '0617632084', DATE_SUB(CURDATE(), INTERVAL 27 DAY), 'actif'),
  (5, 'Yassine Dahmani', 'yassine.dahmani@mail.com', '0614190122', DATE_SUB(CURDATE(), INTERVAL 229 DAY), 'actif'),
  (6, 'Hiba Rachidi', 'hiba.rachidi@mail.com', '0663173248', DATE_SUB(CURDATE(), INTERVAL 454 DAY), 'actif'),
  (7, 'Nadia Berrada', 'nadia.berrada@mail.com', '0621677814', DATE_SUB(CURDATE(), INTERVAL 256 DAY), 'actif'),
  (8, 'Mehdi Chraibi', 'mehdi.chraibi@mail.com', '0617967017', DATE_SUB(CURDATE(), INTERVAL 444 DAY), 'actif'),
  (9, 'Camille Durand', 'camille.durand@mail.com', '0625334083', DATE_SUB(CURDATE(), INTERVAL 589 DAY), 'actif'),
  (10, 'Thomas Lefevre', 'thomas.lefevre@mail.com', '0690711316', DATE_SUB(CURDATE(), INTERVAL 655 DAY), 'actif'),
  (11, 'Ines Haddad', 'ines.haddad@mail.com', '0683713984', DATE_SUB(CURDATE(), INTERVAL 73 DAY), 'actif'),
  (12, 'Julien Moreau', 'julien.moreau@mail.com', '0616331821', DATE_SUB(CURDATE(), INTERVAL 416 DAY), 'actif'),
  (13, 'Sofia Bennani', 'sofia.bennani@mail.com', '0681239643', DATE_SUB(CURDATE(), INTERVAL 57 DAY), 'actif'),
  (14, 'Lucas Girard', 'lucas.girard@mail.com', '0663251262', DATE_SUB(CURDATE(), INTERVAL 306 DAY), 'actif'),
  (15, 'Amine Fassi', 'amine.fassi@mail.com', '0625698646', DATE_SUB(CURDATE(), INTERVAL 563 DAY), 'actif'),
  (16, 'Manon Petit', 'manon.petit@mail.com', '0681955770', DATE_SUB(CURDATE(), INTERVAL 325 DAY), 'actif'),
  (17, 'Youssef Alaoui', 'youssef.alaoui@mail.com', '0623709851', DATE_SUB(CURDATE(), INTERVAL 195 DAY), 'actif'),
  (18, 'Clara Dubois', 'clara.dubois@mail.com', '0691296997', DATE_SUB(CURDATE(), INTERVAL 594 DAY), 'actif'),
  (19, 'Rachid Belkacem', 'rachid.belkacem@mail.com', '0622674351', DATE_SUB(CURDATE(), INTERVAL 391 DAY), 'actif'),
  (20, 'Emma Roux', 'emma.roux@mail.com', '0682162496', DATE_SUB(CURDATE(), INTERVAL 74 DAY), 'actif'),
  (21, 'Hugo Fontaine', 'hugo.fontaine@mail.com', '0636620528', DATE_SUB(CURDATE(), INTERVAL 643 DAY), 'actif'),
  (22, 'Salma Idrissi', 'salma.idrissi@mail.com', '0664914983', DATE_SUB(CURDATE(), INTERVAL 554 DAY), 'actif'),
  (23, 'Nora Chakir', 'nora.chakir@mail.com', '0669714006', DATE_SUB(CURDATE(), INTERVAL 331 DAY), 'actif'),
  (24, 'Paul Mercier', 'paul.mercier@mail.com', '0656414328', DATE_SUB(CURDATE(), INTERVAL 474 DAY), 'actif'),
  (25, 'Leila Amrani', 'leila.amrani@mail.com', '0633832948', DATE_SUB(CURDATE(), INTERVAL 264 DAY), 'actif'),
  (26, 'Antoine Blanc', 'antoine.blanc@mail.com', '0620702326', DATE_SUB(CURDATE(), INTERVAL 259 DAY), 'actif'),
  (27, 'Samir Loukili', 'samir.loukili@mail.com', '0677619167', DATE_SUB(CURDATE(), INTERVAL 317 DAY), 'inactif'),
  (28, 'Chloe Leroy', 'chloe.leroy@mail.com', '0667401924', DATE_SUB(CURDATE(), INTERVAL 361 DAY), 'inactif'),
  (29, 'Karim Saidi', NULL, '0619223800', DATE_SUB(CURDATE(), INTERVAL 633 DAY), 'actif'),
  (30, 'Fatima Zahra', NULL, '0663272975', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'actif');


-- ---------------------------------------------------------------------
--  4. Abonnements
--  date_fin = date_debut + duree_jours du type : la regle de gestion 4.
--  CAS LIMITE : le membre 30 n'a volontairement aucun abonnement.
-- ---------------------------------------------------------------------
INSERT INTO abonnement (id, membre_id, type_id, date_debut, date_fin, statut) VALUES
  (1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 28 DAY), 'actif'),   -- Ali Benali : mensuel en cours, expire dans 28 jours
  (2, 2, 3, DATE_SUB(CURDATE(), INTERVAL 184 DAY), DATE_ADD(CURDATE(), INTERVAL 181 DAY), 'actif'),   -- Sara Mansouri : annuel, encore 181 jours
  (3, 3, 2, DATE_SUB(CURDATE(), INTERVAL 152 DAY), DATE_SUB(CURDATE(), INTERVAL 62 DAY), 'expire'),   -- CAS LIMITE Omar Karimi : trimestriel expire depuis 62 jours
  (4, 4, 1, DATE_SUB(CURDATE(), INTERVAL 27 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'actif'),   -- Lina Tazi : mensuel, expire dans 3 jours
  (5, 5, 1, DATE_SUB(CURDATE(), INTERVAL 29 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'actif'),   -- CAS LIMITE : expire demain
  (6, 6, 1, DATE_SUB(CURDATE(), INTERVAL 30 DAY), CURDATE(), 'expire'),   -- CAS LIMITE : expire aujourd'hui meme
  (7, 7, 2, DATE_SUB(CURDATE(), INTERVAL 85 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'actif'),   -- expire dans 5 jours
  (8, 8, 1, DATE_SUB(CURDATE(), INTERVAL 21 DAY), DATE_ADD(CURDATE(), INTERVAL 9 DAY), 'actif'),   -- expire dans 9 jours
  (9, 9, 1, DATE_SUB(CURDATE(), INTERVAL 75 DAY), DATE_SUB(CURDATE(), INTERVAL 45 DAY), 'expire'),   -- CAS LIMITE : premier abonnement, suivi d'un renouvellement
  (10, 9, 1, DATE_SUB(CURDATE(), INTERVAL 44 DAY), DATE_SUB(CURDATE(), INTERVAL 14 DAY), 'expire'),
  (11, 9, 2, DATE_SUB(CURDATE(), INTERVAL 13 DAY), DATE_ADD(CURDATE(), INTERVAL 77 DAY), 'actif'),
  (12, 10, 3, DATE_SUB(CURDATE(), INTERVAL 120 DAY), DATE_ADD(CURDATE(), INTERVAL 245 DAY), 'resilie'),   -- CAS LIMITE : annuel resilie en cours de route
  (13, 11, 2, DATE_SUB(CURDATE(), INTERVAL 82 DAY), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 'actif'),
  (14, 12, 3, DATE_SUB(CURDATE(), INTERVAL 220 DAY), DATE_ADD(CURDATE(), INTERVAL 145 DAY), 'actif'),
  (15, 13, 1, DATE_SUB(CURDATE(), INTERVAL 347 DAY), DATE_SUB(CURDATE(), INTERVAL 317 DAY), 'expire'),
  (16, 13, 1, DATE_SUB(CURDATE(), INTERVAL 18 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY), 'actif'),
  (17, 14, 2, DATE_SUB(CURDATE(), INTERVAL 179 DAY), DATE_SUB(CURDATE(), INTERVAL 89 DAY), 'expire'),
  (18, 15, 3, DATE_SUB(CURDATE(), INTERVAL 301 DAY), DATE_ADD(CURDATE(), INTERVAL 64 DAY), 'actif'),
  (19, 16, 3, DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_ADD(CURDATE(), INTERVAL 325 DAY), 'actif'),
  (20, 17, 1, DATE_SUB(CURDATE(), INTERVAL 143 DAY), DATE_SUB(CURDATE(), INTERVAL 113 DAY), 'expire'),
  (21, 17, 1, DATE_SUB(CURDATE(), INTERVAL 22 DAY), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 'actif'),
  (22, 18, 1, DATE_SUB(CURDATE(), INTERVAL 36 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'expire'),
  (23, 19, 2, DATE_SUB(CURDATE(), INTERVAL 336 DAY), DATE_SUB(CURDATE(), INTERVAL 246 DAY), 'expire'),
  (24, 20, 3, DATE_SUB(CURDATE(), INTERVAL 150 DAY), DATE_ADD(CURDATE(), INTERVAL 215 DAY), 'actif'),
  (25, 21, 3, DATE_SUB(CURDATE(), INTERVAL 347 DAY), DATE_ADD(CURDATE(), INTERVAL 18 DAY), 'actif'),
  (26, 22, 2, DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_ADD(CURDATE(), INTERVAL 74 DAY), 'actif'),
  (27, 23, 3, DATE_SUB(CURDATE(), INTERVAL 186 DAY), DATE_ADD(CURDATE(), INTERVAL 179 DAY), 'actif'),
  (28, 24, 1, DATE_SUB(CURDATE(), INTERVAL 317 DAY), DATE_SUB(CURDATE(), INTERVAL 287 DAY), 'expire'),
  (29, 24, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 28 DAY), 'actif'),
  (30, 25, 1, DATE_SUB(CURDATE(), INTERVAL 398 DAY), DATE_SUB(CURDATE(), INTERVAL 368 DAY), 'expire'),
  (31, 25, 1, DATE_SUB(CURDATE(), INTERVAL 24 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), 'actif'),
  (32, 26, 1, DATE_SUB(CURDATE(), INTERVAL 208 DAY), DATE_SUB(CURDATE(), INTERVAL 178 DAY), 'expire'),
  (33, 26, 1, DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'actif'),
  (34, 27, 1, DATE_SUB(CURDATE(), INTERVAL 90 DAY), DATE_SUB(CURDATE(), INTERVAL 60 DAY), 'expire'),
  (35, 27, 1, DATE_SUB(CURDATE(), INTERVAL 18 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY), 'actif'),
  (36, 28, 2, DATE_SUB(CURDATE(), INTERVAL 75 DAY), DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'actif'),
  (37, 29, 1, DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 20 DAY), 'actif');   -- membre sans e-mail : abonnement bien actif


-- ---------------------------------------------------------------------
--  5. Paiements
--  Un paiement par abonnement, encaisse le jour du debut.
--  CAS LIMITE : les deux derniers paiements n'ont pas d'abonnement
--  (abonnement_id NULL) : vente de boisson a l'accueil.
-- ---------------------------------------------------------------------
INSERT INTO paiement (membre_id, abonnement_id, montant, date_paiement, mode) VALUES
  (1, 1, 25.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'virement'),
  (2, 2, 220.00, DATE_SUB(CURDATE(), INTERVAL 184 DAY), 'carte'),
  (3, 3, 65.00, DATE_SUB(CURDATE(), INTERVAL 152 DAY), 'especes'),
  (4, 4, 25.00, DATE_SUB(CURDATE(), INTERVAL 27 DAY), 'virement'),
  (5, 5, 25.00, DATE_SUB(CURDATE(), INTERVAL 29 DAY), 'carte'),
  (6, 6, 25.00, DATE_SUB(CURDATE(), INTERVAL 30 DAY), 'especes'),
  (7, 7, 65.00, DATE_SUB(CURDATE(), INTERVAL 85 DAY), 'virement'),
  (8, 8, 25.00, DATE_SUB(CURDATE(), INTERVAL 21 DAY), 'carte'),
  (9, 9, 25.00, DATE_SUB(CURDATE(), INTERVAL 75 DAY), 'especes'),
  (9, 10, 25.00, DATE_SUB(CURDATE(), INTERVAL 44 DAY), 'carte'),
  (9, 11, 65.00, DATE_SUB(CURDATE(), INTERVAL 13 DAY), 'virement'),
  (10, 12, 220.00, DATE_SUB(CURDATE(), INTERVAL 120 DAY), 'carte'),
  (11, 13, 65.00, DATE_SUB(CURDATE(), INTERVAL 82 DAY), 'especes'),
  (12, 14, 220.00, DATE_SUB(CURDATE(), INTERVAL 220 DAY), 'virement'),
  (13, 15, 25.00, DATE_SUB(CURDATE(), INTERVAL 347 DAY), 'carte'),
  (13, 16, 25.00, DATE_SUB(CURDATE(), INTERVAL 18 DAY), 'virement'),
  (14, 17, 65.00, DATE_SUB(CURDATE(), INTERVAL 179 DAY), 'carte'),
  (15, 18, 220.00, DATE_SUB(CURDATE(), INTERVAL 301 DAY), 'especes'),
  (16, 19, 220.00, DATE_SUB(CURDATE(), INTERVAL 40 DAY), 'virement'),
  (17, 20, 25.00, DATE_SUB(CURDATE(), INTERVAL 143 DAY), 'carte'),
  (17, 21, 25.00, DATE_SUB(CURDATE(), INTERVAL 22 DAY), 'virement'),
  (18, 22, 25.00, DATE_SUB(CURDATE(), INTERVAL 36 DAY), 'carte'),
  (19, 23, 65.00, DATE_SUB(CURDATE(), INTERVAL 336 DAY), 'especes'),
  (20, 24, 220.00, DATE_SUB(CURDATE(), INTERVAL 150 DAY), 'virement'),
  (21, 25, 220.00, DATE_SUB(CURDATE(), INTERVAL 347 DAY), 'carte'),
  (22, 26, 65.00, DATE_SUB(CURDATE(), INTERVAL 16 DAY), 'especes'),
  (23, 27, 220.00, DATE_SUB(CURDATE(), INTERVAL 186 DAY), 'virement'),
  (24, 28, 25.00, DATE_SUB(CURDATE(), INTERVAL 317 DAY), 'carte'),
  (24, 29, 25.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'virement'),
  (25, 30, 25.00, DATE_SUB(CURDATE(), INTERVAL 398 DAY), 'carte'),
  (25, 31, 25.00, DATE_SUB(CURDATE(), INTERVAL 24 DAY), 'virement'),
  (26, 32, 25.00, DATE_SUB(CURDATE(), INTERVAL 208 DAY), 'carte'),
  (26, 33, 25.00, DATE_SUB(CURDATE(), INTERVAL 16 DAY), 'virement'),
  (27, 34, 25.00, DATE_SUB(CURDATE(), INTERVAL 90 DAY), 'carte'),
  (27, 35, 25.00, DATE_SUB(CURDATE(), INTERVAL 18 DAY), 'virement'),
  (28, 36, 65.00, DATE_SUB(CURDATE(), INTERVAL 75 DAY), 'carte'),
  (29, 37, 25.00, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'especes'),
  (1, NULL, 3.50, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'especes'),
  (12, NULL, 12.00, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'carte');


-- ---------------------------------------------------------------------
--  6. Cours
--  Des seances passees (pour l'historique) et a venir (pour le planning).
--  CAS LIMITE : le cours 20 n'a pas de coach affecte (coach_id NULL).
-- ---------------------------------------------------------------------
INSERT INTO cours (id, nom, coach_id, date_cours, heure, places_max) VALUES
  (1, 'Yoga', 1, DATE_SUB(CURDATE(), INTERVAL 14 DAY), '09:00', 15),
  (2, 'Yoga', 1, DATE_SUB(CURDATE(), INTERVAL 7 DAY), '09:00', 15),
  (3, 'Yoga', 1, CURDATE(), '09:00', 15),
  (4, 'Yoga', 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '09:00', 15),
  (5, 'Yoga', 1, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '09:00', 15),
  (6, 'Yoga', 1, DATE_ADD(CURDATE(), INTERVAL 7 DAY), '09:00', 15),
  (7, 'Musculation', 2, DATE_SUB(CURDATE(), INTERVAL 13 DAY), '18:00', 15),
  (8, 'Musculation', 2, DATE_SUB(CURDATE(), INTERVAL 6 DAY), '18:00', 15),
  (9, 'Musculation', 2, CURDATE(), '18:00', 15),
  (10, 'Musculation', 2, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '18:00', 15),
  (11, 'Musculation', 2, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '18:00', 15),
  (12, 'Cardio', 3, DATE_SUB(CURDATE(), INTERVAL 12 DAY), '19:00', 20),
  (13, 'Cardio', 3, DATE_SUB(CURDATE(), INTERVAL 5 DAY), '19:00', 20),
  (14, 'Cardio', 3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '19:00', 20),
  (15, 'Cardio', 3, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '19:00', 20),
  (16, 'Cardio', 3, DATE_ADD(CURDATE(), INTERVAL 6 DAY), '19:00', 20),
  (17, 'Yoga', 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '17:00', 15),
  (18, 'Cardio', 3, DATE_ADD(CURDATE(), INTERVAL 5 DAY), '10:00', 20),
  (19, 'Musculation', NULL, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '20:00', 15);


-- ---------------------------------------------------------------------
--  7. Reservations
--  CAS LIMITE : le cours 3 affiche complet, ses 15 places sont prises.
--  La contrainte UNIQUE (cours_id, membre_id) garantit qu'un membre
--  n'occupe pas deux places sur la meme seance.
-- ---------------------------------------------------------------------
INSERT INTO reservation (cours_id, membre_id, date_reservation) VALUES
  (1, 18, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 16 DAY), '09:15:00')),
  (1, 9, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 16 DAY), '11:15:00')),
  (1, 23, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 15 DAY), '15:15:00')),
  (1, 14, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 17 DAY), '12:00:00')),
  (1, 12, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 16 DAY), '14:30:00')),
  (1, 22, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 19 DAY), '17:30:00')),
  (1, 13, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 16 DAY), '19:00:00')),
  (1, 8, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 18 DAY), '20:45:00')),
  (2, 13, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '11:45:00')),
  (2, 29, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 9 DAY), '09:30:00')),
  (2, 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 12 DAY), '08:00:00')),
  (2, 16, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '17:15:00')),
  (2, 21, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 12 DAY), '09:30:00')),
  (2, 26, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 12 DAY), '08:00:00')),
  (2, 2, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 9 DAY), '17:45:00')),
  (2, 7, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 9 DAY), '18:30:00')),
  (3, 12, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '19:30:00')),
  (3, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '19:15:00')),
  (3, 29, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '08:15:00')),
  (3, 16, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '13:15:00')),
  (3, 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '08:30:00')),
  (3, 23, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '19:30:00')),
  (3, 24, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '13:15:00')),
  (3, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '20:15:00')),
  (3, 21, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '16:30:00')),
  (3, 19, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '17:15:00')),
  (3, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '14:15:00')),
  (3, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '16:45:00')),
  (3, 18, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '19:00:00')),
  (3, 2, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '20:30:00')),
  (3, 25, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '12:15:00')),
  (4, 23, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '17:00:00')),
  (4, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '18:30:00')),
  (4, 12, TIMESTAMP(CURDATE(), '18:00:00')),
  (4, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '20:15:00')),
  (4, 25, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '10:45:00')),
  (4, 29, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '09:45:00')),
  (4, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '14:00:00')),
  (4, 8, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '10:15:00')),
  (4, 4, TIMESTAMP(CURDATE(), '10:45:00')),
  (4, 26, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '17:45:00')),
  (4, 16, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '10:15:00')),
  (4, 7, TIMESTAMP(CURDATE(), '08:00:00')),
  (4, 6, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '19:15:00')),
  (4, 19, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '11:15:00')),
  (5, 9, TIMESTAMP(CURDATE(), '16:15:00')),
  (5, 7, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '13:30:00')),
  (6, 14, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '16:15:00')),
  (6, 5, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:00:00')),
  (6, 2, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '20:15:00')),
  (6, 24, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '08:15:00')),
  (6, 12, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '10:45:00')),
  (6, 15, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '19:00:00')),
  (6, 19, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '08:30:00')),
  (6, 17, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:45:00')),
  (6, 29, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 6 DAY), '16:00:00')),
  (6, 20, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 5 DAY), '11:30:00')),
  (7, 25, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 18 DAY), '15:00:00')),
  (7, 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 14 DAY), '15:30:00')),
  (8, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '19:30:00')),
  (8, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 11 DAY), '11:45:00')),
  (8, 29, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '14:00:00')),
  (8, 7, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '15:30:00')),
  (8, 23, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '18:15:00')),
  (8, 9, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '09:15:00')),
  (8, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 9 DAY), '20:00:00')),
  (8, 25, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '19:30:00')),
  (8, 18, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '12:15:00')),
  (8, 16, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '11:00:00')),
  (8, 26, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '15:15:00')),
  (9, 6, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '14:15:00')),
  (9, 23, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '13:00:00')),
  (9, 14, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '08:30:00')),
  (9, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '15:45:00')),
  (9, 13, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '14:30:00')),
  (10, 20, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '20:15:00')),
  (10, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '20:15:00')),
  (10, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '18:30:00')),
  (10, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '10:45:00')),
  (10, 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:30:00')),
  (10, 8, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '20:15:00')),
  (10, 23, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '09:30:00')),
  (10, 24, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '18:00:00')),
  (10, 9, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:15:00')),
  (10, 19, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '12:00:00')),
  (11, 1, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '09:15:00')),
  (11, 11, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:15:00')),
  (11, 18, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '12:30:00')),
  (11, 14, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '20:15:00')),
  (11, 9, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:15:00')),
  (11, 20, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:00:00')),
  (11, 5, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:00:00')),
  (11, 2, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '19:15:00')),
  (11, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '15:15:00')),
  (12, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 14 DAY), '14:30:00')),
  (12, 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '10:00:00')),
  (12, 22, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '18:30:00')),
  (12, 21, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 16 DAY), '10:00:00')),
  (12, 14, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '18:45:00')),
  (12, 25, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 17 DAY), '18:30:00')),
  (12, 16, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 17 DAY), '11:30:00')),
  (12, 18, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '15:15:00')),
  (12, 13, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 14 DAY), '12:45:00')),
  (12, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '12:30:00')),
  (12, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 15 DAY), '16:30:00')),
  (12, 7, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 14 DAY), '08:30:00')),
  (12, 26, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 14 DAY), '13:15:00')),
  (12, 6, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '13:45:00')),
  (12, 29, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '15:30:00')),
  (12, 12, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 17 DAY), '18:15:00')),
  (13, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '10:45:00')),
  (13, 25, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '08:45:00')),
  (13, 1, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '12:30:00')),
  (13, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '09:15:00')),
  (13, 9, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '14:30:00')),
  (14, 16, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '20:00:00')),
  (14, 5, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '20:15:00')),
  (14, 10, TIMESTAMP(CURDATE(), '08:00:00')),
  (14, 24, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '18:30:00')),
  (14, 20, TIMESTAMP(CURDATE(), '14:45:00')),
  (14, 21, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '08:00:00')),
  (14, 26, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '18:15:00')),
  (14, 2, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '12:00:00')),
  (14, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '20:00:00')),
  (14, 14, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '16:00:00')),
  (14, 19, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '09:45:00')),
  (14, 22, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '20:00:00')),
  (14, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '11:15:00')),
  (15, 24, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '15:30:00')),
  (15, 21, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '17:15:00')),
  (15, 15, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '17:15:00')),
  (15, 16, TIMESTAMP(CURDATE(), '12:30:00')),
  (15, 13, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '17:15:00')),
  (16, 16, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '12:00:00')),
  (16, 2, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '18:45:00')),
  (17, 23, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '16:15:00')),
  (17, 17, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:45:00')),
  (17, 10, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '12:45:00')),
  (17, 15, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '16:45:00')),
  (17, 24, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '14:15:00')),
  (17, 29, TIMESTAMP(CURDATE(), '09:00:00')),
  (18, 24, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '17:30:00')),
  (18, 17, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '19:30:00')),
  (18, 9, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '15:45:00')),
  (18, 12, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:15:00')),
  (19, 16, TIMESTAMP(CURDATE(), '14:30:00')),
  (19, 22, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:30:00'));


-- ---------------------------------------------------------------------
--  8. Comptes de connexion
--  Mots de passe : fitzone2026 pour l'admin, membre2026 pour les membres.
--  Les empreintes viennent de password_hash() : jamais de mot de passe
--  en clair dans la base.
--  CAS LIMITE : le compte admin n'est rattache a aucun membre.
-- ---------------------------------------------------------------------
INSERT INTO utilisateur (email, mot_de_passe_hash, role, membre_id) VALUES
  ('contact@fitzone.com', '$2y$10$dfUEWIdC5nb3h6isEmjJs.y3NYXCL46V4mZgKGPr31BkZ0SIyh6Wu',  'admin',  NULL),
  ('ali@mail.com',        '$2y$10$cOwcZAVJW45jHtR3hAEjLOJZrrhsQDPn/NbCxahUj3HQ.2msFodqm', 'membre', 1),
  ('sara@mail.com',       '$2y$10$cOwcZAVJW45jHtR3hAEjLOJZrrhsQDPn/NbCxahUj3HQ.2msFodqm', 'membre', 2),
  ('omar@mail.com',       '$2y$10$cOwcZAVJW45jHtR3hAEjLOJZrrhsQDPn/NbCxahUj3HQ.2msFodqm', 'membre', 3),
  ('lina@mail.com',       '$2y$10$cOwcZAVJW45jHtR3hAEjLOJZrrhsQDPn/NbCxahUj3HQ.2msFodqm', 'membre', 4);


-- ---------------------------------------------------------------------
--  9. Verification du chargement
-- ---------------------------------------------------------------------
SELECT 'membre' AS nom_table, COUNT(*) AS lignes FROM membre
UNION ALL SELECT 'type_abonnement', COUNT(*) FROM type_abonnement
UNION ALL SELECT 'abonnement',      COUNT(*) FROM abonnement
UNION ALL SELECT 'paiement',        COUNT(*) FROM paiement
UNION ALL SELECT 'coach',           COUNT(*) FROM coach
UNION ALL SELECT 'cours',           COUNT(*) FROM cours
UNION ALL SELECT 'reservation',     COUNT(*) FROM reservation
UNION ALL SELECT 'utilisateur',     COUNT(*) FROM utilisateur;


-- =====================================================================
--  10. CAS D'ERREUR ATTENDUS
--
--  Ces instructions DOIVENT echouer : c'est la preuve que les
--  contraintes protegent la base. Decommentez-les une par une pendant
--  la soutenance ; le code d'erreur MySQL attendu est indique.
-- =====================================================================

-- a) Doublon de reservation : un membre deux fois sur la meme seance
--    Erreur 1062 : Duplicate entry for key 'uq_reservation'
-- INSERT INTO reservation (cours_id, membre_id) VALUES (1, 1), (1, 1);

-- b) Abonnement qui finit avant de commencer
--    Erreur 3819 : Check constraint 'ck_abo_dates' is violated
-- INSERT INTO abonnement (membre_id, type_id, date_debut, date_fin)
--   VALUES (1, 1, '2026-12-01', '2026-11-01');

-- c) Montant negatif
--    Erreur 3819 : Check constraint 'ck_paiement_montant' is violated
-- INSERT INTO paiement (membre_id, montant, date_paiement, mode)
--   VALUES (1, -50, CURDATE(), 'carte');

-- d) Abonnement sur un type qui n'existe pas
--    Erreur 1452 : Cannot add or update a child row (contrainte fk_abo_type)
-- INSERT INTO abonnement (membre_id, type_id, date_debut, date_fin)
--   VALUES (1, 99, CURDATE(), CURDATE());

-- e) Suppression d'un type encore souscrit
--    Erreur 1451 : Cannot delete or update a parent row (contrainte fk_abo_type)
-- DELETE FROM type_abonnement WHERE id = 1;

-- f) Deux membres avec la meme adresse e-mail
--    Erreur 1062 : Duplicate entry 'ali@mail.com' for key 'uq_membre_email'
-- INSERT INTO membre (nom, email, date_inscription)
--   VALUES ('Homonyme', 'ali@mail.com', CURDATE());

-- g) Cours sans place
--    Erreur 3819 : Check constraint 'ck_cours_places' is violated
-- INSERT INTO cours (nom, date_cours, heure, places_max)
--   VALUES ('Test', CURDATE(), '10:00', 0);
