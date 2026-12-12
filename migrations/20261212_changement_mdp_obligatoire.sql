-- Changement obligatoire du mot de passe
--   doit_changer_mdp = 1 : l'utilisateur utilise un mot de passe donné par le super administrateur
--   (création du compte ou réinitialisation). À sa prochaine connexion, il est obligé
--   d'en choisir un nouveau, que lui seul connaîtra. Le drapeau repasse alors à 0.
--
-- Les comptes déjà existants ne sont pas forcés (DEFAULT 0).

ALTER TABLE utilisateurs
    ADD COLUMN doit_changer_mdp TINYINT(1) NOT NULL DEFAULT 0 AFTER password;
