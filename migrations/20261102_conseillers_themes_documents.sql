-- Séances plénières et consultations publiques :
--   1. nouveau rôle « conseiller_membre » ;
--   2. thème de chaque consultation (économie, social, culturel, environnemental) ;
--   3. documents rattachés à une consultation, avec leur auteur et leur date d'ajout.

ALTER TABLE utilisateurs
    MODIFY role ENUM('super_admin', 'agent_ministere', 'point_focal', 'conseiller_membre')
        COLLATE utf8mb4_unicode_ci NOT NULL;

-- NULL autorisé pour les consultations déjà publiées (affichées « Non classée »),
-- le formulaire de création rend le thème obligatoire
ALTER TABLE consultations
    ADD COLUMN theme ENUM('economie', 'social', 'culturel', 'environnemental')
        COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER contenu,
    ADD KEY idx_consultations_theme (theme);

-- id_consultation : document joint à une consultation (public, téléchargeable par les citoyens)
--                   ou note d'un conseiller membre liée à une consultation (confidentiel)
-- id_auteur       : compte qui a téléversé le document
ALTER TABLE documents
    ADD COLUMN id_consultation INT DEFAULT NULL,
    ADD COLUMN id_auteur INT DEFAULT NULL,
    ADD COLUMN date_ajout DATETIME DEFAULT CURRENT_TIMESTAMP,
    ADD KEY idx_doc_consultation (id_consultation, est_public),
    ADD CONSTRAINT fk_documents_consultation FOREIGN KEY (id_consultation)
        REFERENCES consultations (id_consultation) ON DELETE SET NULL,
    ADD CONSTRAINT fk_documents_auteur FOREIGN KEY (id_auteur)
        REFERENCES utilisateurs (id) ON DELETE SET NULL;

-- Compte de démonstration du conseiller membre (mot de passe : Conseil@2026).
-- À SUPPRIMER avant toute mise en production :
--     DELETE FROM utilisateurs WHERE username = 'demo_conseil';
INSERT INTO utilisateurs (username, password, role) VALUES
    ('demo_conseil', '$2y$12$r3vJSJYm7lsoYepZlMhaPuW21TR1.jFJjSvTL6VDBRD7S6CVoDy4.', 'conseiller_membre')
ON DUPLICATE KEY UPDATE password = VALUES(password), role = VALUES(role);
