-- Suppression du rôle « conseiller_membre »
--
-- AVANT DE LANCER : exporter la base (phpMyAdmin › Exporter) — les suppressions sont définitives.
--
-- Ce que fait ce script :
--   1. supprime les comptes de rôle conseiller_membre ;
--      les documents qu'ils avaient partagés sont CONSERVÉS : leur auteur passe à NULL
--      (clé étrangère fk_documents_auteur ... ON DELETE SET NULL) et ils restent confidentiels ;
--   2. retire conseiller_membre de la liste des rôles possibles.
-- Les anciennes entrées du journal d'audit ne changent pas (il est en ajout seul) :
-- includes/audit.php garde le libellé du rôle pour pouvoir les relire.

-- 0. (Facultatif) Voir ce qui va être touché
-- SELECT id, username FROM utilisateurs WHERE role = 'conseiller_membre';
-- SELECT d.id_document, d.nom_affichage FROM documents d
--   JOIN utilisateurs u ON u.id = d.id_auteur WHERE u.role = 'conseiller_membre';

-- (Facultatif) Pour supprimer AUSSI les notes partagées par les conseillers, décommenter
-- la ligne suivante AVANT l'étape 1 (les fichiers restent alors dans uploads/documents/) :
-- DELETE d FROM documents d JOIN utilisateurs u ON u.id = d.id_auteur WHERE u.role = 'conseiller_membre';

-- 1. Comptes des conseillers membres
DELETE FROM utilisateurs WHERE role = 'conseiller_membre';

-- 2. Liste des rôles
ALTER TABLE utilisateurs
    MODIFY role ENUM('super_admin', 'agent_ministere', 'point_focal')
        COLLATE utf8mb4_unicode_ci NOT NULL;
