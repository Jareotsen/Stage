-- =====================================================================
-- ARMP (id_struc = 19) — informations vérifiées le 9 novembre 2026.
-- Mêmes règles que 20261109_structure_donnees_verifiees.sql :
-- un champ déjà rempli n'est remplacé que s'il est inexact ou périmé.
-- =====================================================================

START TRANSACTION;

UPDATE structure SET
    -- Nom officiel : « Agence » (et non « Autorité ») de Régulation des Marchés Publics
    nom_struc = 'Agence de Régulation des Marchés Publics (ARMP)',
    -- « Libreville, Gabon » était une valeur provisoire : remplacée par l'adresse officielle
    adresse   = CASE WHEN adresse IS NULL OR adresse IN ('', 'Libreville, Gabon')
                     THEN '4e étage, Immeuble Arambo, Boulevard Triomphal Omar Bongo Ondimba, BP 4042, Libreville'
                     ELSE adresse END,
    telephone = COALESCE(NULLIF(telephone,''), '+241 66 27 51 83'),
    site_web  = COALESCE(NULLIF(site_web,''), 'http://armp.ga/'),
    mission   = COALESCE(NULLIF(mission,''),
'Autorité administrative indépendante chargée de la régulation du système de passation des marchés publics et des conventions de délégation de service public.'),
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Cyr Symphorien Mouckaga'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Secrétaire permanent'),
    dirigeant_depuis   = COALESCE(dirigeant_depuis, '2024-01-22'),
    historique = COALESCE(NULLIF(historique,''),
'• 2012 : création de l''ARMP, en même temps que l''adoption du Code des marchés publics (décret n°0254/PR/MEEDD), pour séparer la passation des marchés de leur régulation.
• 17 janvier 2018 : nouveau Code des marchés publics (décret n°0027/PR/MEPPDD).
• 22 janvier 2024 : le Conseil des ministres nomme Cyr Symphorien Mouckaga Secrétaire permanent ; il est installé le 2 février 2024 par le ministre de l''Économie, Mays Mouissi.
• 30 mai 2025 : le Conseil des ministres constate que 93,25 % des marchés de l''exercice 2025, en valeur, ont été attribués de gré à gré (plafond légal : 15 %), et recommande de réviser le Code et de renforcer les prérogatives de l''ARMP.
• Décembre 2025 : atelier à Libreville, avec la Banque mondiale et la BAD, sur l''accès des PME à capitaux gabonais aux marchés de l''État.'),
    composition = COALESCE(NULLIF(composition,''),
'• Conseil de régulation : organe délibérant.
• Secrétariat permanent : direction opérationnelle, assurée par le Secrétaire permanent.
• Missions : assister les autorités dans la définition des politiques et de la réglementation, former les acteurs de la commande publique, réaliser des audits techniques indépendants et régler à l''amiable les litiges nés de la passation et de l''exécution des marchés et des délégations de service public.')
WHERE id_struc = 19;

COMMIT;
