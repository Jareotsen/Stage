-- Journal d'audit : qui a fait quoi, quand, depuis où et sur quel élément.
-- Rempli par includes/audit.php (fonction journaliser()), consulté dans
-- views/super_admin/journal_audit.php (super administrateur uniquement).
--
-- La table est aussi créée automatiquement au premier enregistrement si
-- cette migration n'a pas été passée.
--
-- Pas de clé étrangère vers utilisateurs : la trace doit survivre à la
-- suppression du compte (identifiant et rôle sont copiés dans chaque ligne).

CREATE TABLE IF NOT EXISTS journal_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_action DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_utilisateur INT NULL,
    username VARCHAR(50) NULL,
    role VARCHAR(30) NULL,
    categorie VARCHAR(30) NOT NULL,
    action VARCHAR(60) NOT NULL,
    resultat ENUM('succes','echec') NOT NULL DEFAULT 'succes',
    cible_type VARCHAR(30) NULL,
    cible_id VARCHAR(50) NULL,
    cible_libelle VARCHAR(255) NULL,
    details TEXT NULL,
    ip VARCHAR(45) NULL,
    navigateur VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_audit_date (date_action),
    KEY idx_audit_utilisateur (username, date_action),
    KEY idx_audit_categorie (categorie, date_action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal en ajout seul : toute modification ou suppression est refusée.
-- (Pour purger un jour d'anciennes lignes, un administrateur de la base doit
-- d'abord supprimer ces déclencheurs directement dans MySQL.)
DROP TRIGGER IF EXISTS journal_audit_non_update;
CREATE TRIGGER journal_audit_non_update BEFORE UPDATE ON journal_audit FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le journal d''audit ne peut pas être modifié.';

DROP TRIGGER IF EXISTS journal_audit_non_delete;
CREATE TRIGGER journal_audit_non_delete BEFORE DELETE ON journal_audit FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le journal d''audit ne peut pas être supprimé.';
