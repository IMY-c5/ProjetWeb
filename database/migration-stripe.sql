-- =====================================================================
--  FITZONE - Ajout de la reference de paiement externe (Stripe)
--
--  A executer UNE SEULE FOIS sur une base deja installee.
--  Si vous reimportez schema.sql depuis zero, la colonne y est deja :
--  ce fichier devient inutile.
--
--  Import : phpMyAdmin > base fitzone > Importer > choisir ce fichier.
-- =====================================================================

USE fitzone;

-- La colonne garde l'identifiant de la session Stripe (cs_test_...).
-- Elle reste NULL pour les encaissements saisis a la main au comptoir.
ALTER TABLE paiement
  ADD COLUMN reference_externe VARCHAR(255) DEFAULT NULL AFTER mode;

-- UNIQUE : deux paiements ne peuvent pas porter la meme reference.
-- C'est la base elle-meme qui empeche le double encaissement si le client
-- recharge la page de retour ou clique deux fois.
ALTER TABLE paiement
  ADD UNIQUE KEY uq_paiement_reference (reference_externe);

-- Verification
SELECT COUNT(*) AS paiements, COUNT(reference_externe) AS payes_en_ligne FROM paiement;
