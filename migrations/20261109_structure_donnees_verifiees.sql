-- =====================================================================
-- Enrichissement de la table `structure` avec des informations vérifiées
-- (recherches du 9 novembre 2026 — sources dans le compte rendu associé).
--
-- Règles appliquées :
--   1. Un champ déjà rempli n'est JAMAIS écrasé, sauf s'il est périmé
--      (dirigeant remplacé, institution renommée, faute de frappe).
--      → les compléments passent par COALESCE(NULLIF(champ,''), valeur).
--   2. Seules les informations confirmées par une source fiable sont saisies ;
--      ce qui n'a pas pu être vérifié reste vide.
--
-- Sauvegarde préalable : migrations/sauvegardes/structure_avant_enrichissement_20261109.sql
-- =====================================================================

START TRANSACTION;

-- ---------------------------------------------------------------------
-- 1 et 3. Cour constitutionnelle (deux lignes : catégories 1 et 3)
-- ---------------------------------------------------------------------
UPDATE structure SET
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président'),
    composition = COALESCE(NULLIF(composition,''),
'• Neuf juges : trois désignés par le Président de la République, deux par le Président du Sénat, deux par le Président de l''Assemblée nationale et deux par le Conseil supérieur de la magistrature (Constitution de 2024).
• Le Président est élu par ses pairs pour un mandat de huit ans.'),
    historique = COALESCE(NULLIF(historique,''),
'• 1991 : création par la Constitution du 26 mars 1991. Marie-Madeleine Mborantsuo la préside de 1991 à 2023.
• 2023 : Dieudonné Aba''a Owono prend la tête de la Cour pendant la Transition.
• 29 décembre 2025 : les neuf juges de la Cour de la Ve République prêtent serment ; Dieudonné Aba''a Owono est reconduit à l''unanimité à la présidence (élu le 27 décembre 2025).')
WHERE id_struc IN (1, 3);

-- ---------------------------------------------------------------------
-- 2. Sénat — dirigeante PÉRIMÉE (Paulette Missambo présidait le Sénat de la Transition)
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = 'Huguette Yvonne Nyana Ekoume épouse Awori Onanga',
    fonction_dirigeant = 'Présidente du Sénat',
    dirigeant_depuis   = '2025-12-17',
    telephone = COALESCE(NULLIF(telephone,''), '+241 07 67 53 59'),
    site_web  = COALESCE(NULLIF(site_web,''), 'https://senat.ga/'),
    composition = COALESCE(NULLIF(composition,''), '• 70 sénateurs.'),
    historique = COALESCE(NULLIF(historique,''),
'• 17 décembre 2025 : Huguette Nyana Ekoume est élue présidente du Sénat de la Ve République et succède à Paulette Missambo, présidente du Sénat de la Transition.')
WHERE id_struc = 2;

-- ---------------------------------------------------------------------
-- 4. Conseil d'État
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Andréa Apoungo épouse Amvane'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Première présidente')
WHERE id_struc = 4;

-- ---------------------------------------------------------------------
-- 5. Cour des comptes — dirigeant PÉRIMÉ
--    (CSM du 16 septembre 2026, Port-Gentil ; prédécesseur : Alex Euv Moutsiangou)
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = 'Pamphile Moussavou Ibouanga',
    fonction_dirigeant = 'Premier président',
    dirigeant_depuis   = '2026-09-16',
    telephone = COALESCE(NULLIF(telephone,''), '+241 11 70 40 15'),
    email     = COALESCE(NULLIF(email,''), 'contact@courcomptes.ga'),
    site_web  = COALESCE(NULLIF(site_web,''), 'https://courcomptes.ga/'),
    historique = COALESCE(NULLIF(historique,''),
'• 16 septembre 2026 : le Conseil supérieur de la magistrature, réuni à Port-Gentil, nomme Pamphile Moussavou Ibouanga Premier président, en remplacement d''Alex Euv Moutsiangou.
• 5 octobre 2026 : il préside l''audience solennelle de rentrée judiciaire 2026-2027.')
WHERE id_struc = 5;

-- ---------------------------------------------------------------------
-- 6. Cour de cassation — dirigeante PÉRIMÉE
--    (CSM du 16 septembre 2026, titre rectifié par l'erratum du 30 septembre 2026)
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = 'André Wora Alonda',
    fonction_dirigeant = 'Premier président',
    dirigeant_depuis   = '2026-09-16',
    historique = COALESCE(NULLIF(historique,''),
'• 16 septembre 2026 : le Conseil supérieur de la magistrature nomme André Wora Alonda à la tête de la Cour (titre de Premier président confirmé par erratum le 30 septembre 2026). Il succède à Julienne Olga Nzamba Massounga épouse Tchikaya.
• Octobre 2026 : installation lors de la rentrée judiciaire 2026-2027.')
WHERE id_struc = 6;

-- ---------------------------------------------------------------------
-- 7. CESE → CESEC — nom PÉRIMÉ (institution de la Ve République, compétence culturelle ajoutée)
-- ---------------------------------------------------------------------
UPDATE structure SET
    nom_struc = 'Conseil Économique, Social, Environnemental et Culturel (CESEC)',
    sigle     = 'CESEC',
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Guy-Bertrand Mapangou'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président'),
    dirigeant_depuis   = COALESCE(dirigeant_depuis, '2025-12-29'),
    historique = COALESCE(NULLIF(historique,''),
'• Mai 2025 : Solange Marthe Nguiakie est nommée présidente du CESE, en remplacement de Séraphin Moundounga.
• 16 décembre 2025 : les premiers membres du CESEC de la Ve République sont élus par leurs pairs ; la compétence culturelle s''ajoute aux volets économique, social et environnemental.
• 29 décembre 2025 : un décret présidentiel nomme le Bureau, présidé par Guy-Bertrand Mapangou (passation de charges le 31 décembre 2025).
• 2026 : première session ordinaire ouverte le 17 février ; deuxième session du 1er au 29 septembre.')
WHERE id_struc = 7;

-- ---------------------------------------------------------------------
-- 8. APDPVP (dirigeant vide, texte et date manquants)
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Joël Dominique Ledaga'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président'),
    date_creation      = COALESCE(date_creation, '2011-09-25'),
    texte_fondateur    = COALESCE(NULLIF(texte_fondateur,''), 'Loi n°001/2011 du 25 septembre 2011, modifiée par la loi n°025/2023 du 12 juillet 2023'),
    historique = COALESCE(NULLIF(historique,''),
'• 25 septembre 2011 : la loi n°001/2011 crée la Commission nationale pour la protection des données à caractère personnel (CNPDCP).
• 12 juillet 2023 : la loi n°025/2023 transforme la CNPDCP en Autorité pour la protection des données personnelles et de la vie privée (APDPVP).
• Mars 2026 : voyage d''étude auprès de la CNIL (France) dans le cadre du programme « Gabon Digital ».')
WHERE id_struc = 8;

-- ---------------------------------------------------------------------
-- 9. CNDH
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Bertrand Homa Moussavou'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président'),
    historique = COALESCE(NULLIF(historique,''),
'• 21 novembre 2024 : la loi n°023/2024 réorganise la Commission, autorité administrative indépendante, pluraliste et apolitique dotée de la personnalité juridique.'),
    composition = COALESCE(NULLIF(composition,''),
'• Le Président de la Commission préside également le Bureau exécutif (loi n°023/2024).')
WHERE id_struc = 9;

-- ---------------------------------------------------------------------
-- 10. HAC — faute de frappe dans le nom du président, date de création inexacte
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = 'Germain Ngoyo Moussavou',
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président'),
    date_creation      = '2018-02-23',
    texte_fondateur    = COALESCE(NULLIF(texte_fondateur,''), 'Ordonnance n°010/PR/2018 du 23 février 2018'),
    historique = COALESCE(NULLIF(historique,''),
'• 23 février 2018 : l''ordonnance n°010/PR/2018 crée la Haute Autorité de la Communication, qui remplace le Conseil national de la communication (CNC).
• 2022 : Germain Ngoyo Moussavou est nommé président pour un mandat de cinq ans.
• 2023 : la loi n°014/2023 réorganise l''institution.
• 17 février 2026 : la HAC suspend l''accès aux réseaux sociaux.')
WHERE id_struc = 10;

-- ---------------------------------------------------------------------
-- 11. Médiateur de la République
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Guy Rossatanga-Rignault'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Médiateur de la République, Défenseur des droits'),
    dirigeant_depuis   = COALESCE(dirigeant_depuis, '2026-10-15'),
    composition = COALESCE(NULLIF(composition,''),
'• Le Médiateur est nommé par décret du Président de la République, après consultation des présidents de l''Assemblée nationale et du Sénat, pour un mandat de cinq ans renouvelable une fois.'),
    historique = COALESCE(NULLIF(historique,''),
'• 23 mars 2022 : la loi n°002/2022 organise la Médiature de la République.
• 15 octobre 2026 : le Conseil des ministres nomme le Pr Guy Rossatanga-Rignault, ancien ministre de la Justice et ancien Secrétaire général de la Présidence, en remplacement d''Alexis Boutamba Mbina.')
WHERE id_struc = 11;

-- ---------------------------------------------------------------------
-- 12. CND → CNDPC — nom et sigle PÉRIMÉS
-- ---------------------------------------------------------------------
UPDATE structure SET
    nom_struc = 'Commission Nationale de la Démocratie et de la Participation Citoyenne (CNDPC)',
    sigle     = 'CNDPC',
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Séraphin Moundounga'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président'),
    dirigeant_depuis   = COALESCE(dirigeant_depuis, '2026-05-22'),
    historique = COALESCE(NULLIF(historique,''),
'• 26 février 2026 : le Conseil des ministres adopte l''ordonnance qui transforme le Conseil national de la démocratie (CND) en Commission nationale de la démocratie et de la participation citoyenne (CNDPC), pour l''aligner sur l''architecture de la Ve République. Elle devient aussi un observatoire de la vie politique et des campagnes électorales.
• 22 mai 2026 : Séraphin Moundounga est nommé président, en remplacement de Séraphin Ndaot Rembogo.')
WHERE id_struc = 12;

-- ---------------------------------------------------------------------
-- 13. CNLCEI — nom et sigle PÉRIMÉS (« Corruption » ajoutée en 2021 ; sigle mal orthographié)
-- ---------------------------------------------------------------------
UPDATE structure SET
    nom_struc = 'Commission Nationale de Lutte contre la Corruption et l''Enrichissement Illicite (CNLCEI)',
    sigle     = 'CNLCEI',
    date_creation   = COALESCE(date_creation, '2003-05-07'),
    texte_fondateur = COALESCE(NULLIF(texte_fondateur,''), 'Loi n°003/2003 du 7 mai 2003, modifiée par la loi n°042/2020')
WHERE id_struc = 13;

-- ---------------------------------------------------------------------
-- 14. Contrôle général d'État
-- ---------------------------------------------------------------------
UPDATE structure SET
    historique = COALESCE(NULLIF(historique,''),
'• 28 septembre 2023 : le Conseil des ministres adopte l''ordonnance qui crée le Contrôle général d''État et supprime l''Agence nationale de vérification et d''audit (ANAVEA). L''ordonnance est ensuite ratifiée par le Parlement.
• 6 mars 2026 : le décret n°00047/PR fixe la composition des cabinets du Contrôleur général d''État et de son adjoint.'),
    composition = COALESCE(NULLIF(composition,''),
'• Autorité administrative indépendante placée sous l''autorité d''un Contrôleur général d''État, assisté d''un adjoint.
• Contrôleurs issus de la fonction publique, ainsi que d''officiers supérieurs et d''agents des forces de défense et de sécurité.
• Services d''appui, inspections générales et agence comptable.
• Peut se saisir d''office ou être saisi de toute affaire relevant de sa compétence.')
WHERE id_struc = 14;

-- ---------------------------------------------------------------------
-- 15. ANIF — dirigeante PÉRIMÉE
-- ---------------------------------------------------------------------
UPDATE structure SET
    directeur_general  = 'Guennolet Boumas Ngabina',
    fonction_dirigeant = 'Directeur général',
    dirigeant_depuis   = NULL
WHERE id_struc = 15;

-- 16. ARSEE : données déjà à jour (Jean Cruz Lessagui, installé le 27 octobre 2026) — aucune modification.

-- ---------------------------------------------------------------------
-- 17. ARTF — nom PÉRIMÉ (« Autorité », pas « Agence »)
-- ---------------------------------------------------------------------
UPDATE structure SET
    nom_struc = 'Autorité de Régulation des Transports Ferroviaires (ARTF)',
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Ludovic Megne Ndong'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président du Conseil de régulation'),
    date_creation      = COALESCE(date_creation, '2010-02-25'),
    texte_fondateur    = COALESCE(NULLIF(texte_fondateur,''), 'Ordonnance n°017/PR/2010 du 25 février 2010'),
    composition = COALESCE(NULLIF(composition,''),
'• Conseil de régulation, présidé par Ludovic Megne Ndong (installé en juin 2026, en remplacement de François Banga Eboumi).
• Secrétariat exécutif, dirigé par Northon Joseph Messan (nommé le 8 octobre 2026, en fonction depuis le 27 octobre 2026, en remplacement du Dr Adrien Moukabi).')
WHERE id_struc = 17;

-- ---------------------------------------------------------------------
-- 18. ARCEP — nom PÉRIMÉ (« Autorité », pas « Agence »)
-- ---------------------------------------------------------------------
UPDATE structure SET
    nom_struc = 'Autorité de Régulation des Communications Électroniques et des Postes (ARCEP)',
    directeur_general  = COALESCE(NULLIF(directeur_general,''), 'Célestin Kadjidja'),
    fonction_dirigeant = COALESCE(NULLIF(fonction_dirigeant,''), 'Président du Conseil de régulation'),
    dirigeant_depuis   = COALESCE(dirigeant_depuis, '2023-09-28'),
    date_creation      = COALESCE(date_creation, '2012-02-12'),
    texte_fondateur    = COALESCE(NULLIF(texte_fondateur,''), 'Ordonnance n°00000008/PR/2012 du 12 février 2012, ratifiée par la loi n°006/2012 du 13 août 2012'),
    historique = COALESCE(NULLIF(historique,''),
'• 27 juin 2001 : les lois n°005/2001 et n°006/2001 créent l''ARTEL (télécommunications) et l''ARPOSTE (postes).
• 12 février 2012 : l''ordonnance n°00000008/PR/2012 fusionne les deux régulateurs en une seule autorité, l''ARCEP (ratifiée par la loi du 13 août 2012).
• 28 septembre 2023 : Célestin Kadjidja est nommé président du Conseil de régulation.')
WHERE id_struc = 18;

-- 19. ARMP : aucune information récente vérifiable trouvée — aucune modification.

COMMIT;
