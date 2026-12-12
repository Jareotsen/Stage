<?php
/* =========================================================
   JOURNAL D'AUDIT
   Trace qui a fait quoi, quand, depuis où et sur quel élément.

   Usage, APRÈS que l'action a réussi (après le commit d'une transaction,
   sinon un rollback effacerait aussi la trace) :

       journaliser($db, 'categorie.renommage', [
           'cible_type'    => 'categorie',
           'cible_id'      => $idCat,
           'cible_libelle' => $nouveauNom,
           'details'       => ['Nom' => ['avant' => $ancienNom, 'apres' => $nouveauNom]],
       ]);

   - L'auteur (id, identifiant, rôle), l'adresse IP et le navigateur sont
     lus automatiquement dans la session et la requête.
   - L'identifiant et le rôle sont COPIÉS dans le journal : la trace reste
     lisible même après la suppression du compte.
   - Le journal est en ajout seul : des déclencheurs MySQL refusent toute
     modification ou suppression de ses lignes.
   - Une panne du journal ne bloque jamais l'action de l'utilisateur
     (l'incident est noté dans le log PHP).
   - Aucun mot de passe ni contenu sensible ne doit être passé dans 'details'.
   ========================================================= */

// action => libellé affiché. La catégorie est la partie avant le point.
const AUDIT_ACTIONS = [
    'connexion.reussie'         => 'Connexion réussie',
    'connexion.echec'           => 'Échec de connexion',
    'connexion.bloquee'         => 'Connexion bloquée (trop de tentatives)',
    'connexion.deconnexion'     => 'Déconnexion',
    'compte.creation'           => 'Création d’un compte',
    'compte.modification'       => 'Modification d’un compte',
    'compte.suppression'        => 'Suppression d’un compte',
    'compte.reinitialisation_mdp' => 'Réinitialisation d’un mot de passe',
    'compte.changement_mdp'     => 'Changement de son mot de passe',
    'categorie.creation'        => 'Création d’une catégorie',
    'categorie.renommage'       => 'Renommage d’une catégorie',
    'categorie.suppression'     => 'Suppression d’une catégorie',
    'structure.modification'    => 'Modification de la fiche structure',
    'actualite.creation'        => 'Publication d’une actualité',
    'actualite.suppression'     => 'Suppression d’une actualité',
    'consultation.creation'     => 'Ouverture d’une consultation',
    'consultation.cloture'      => 'Clôture d’une consultation',
    'moderation.validation'     => 'Validation d’une contribution',
    'moderation.rejet'          => 'Rejet d’une contribution',
    'document.ajout'            => 'Ajout d’un document',
    'document.suppression'      => 'Suppression d’un document',
    'document.telechargement'   => 'Téléchargement d’un document confidentiel',
    'export.statistiques'       => 'Export des statistiques',
    'export.journal'            => 'Export du journal d’audit',
    'assistant.question'        => 'Question à l’assistant IA',
];

// catégorie => [libellé, classe de couleur du badge]
const AUDIT_CATEGORIES = [
    'connexion'    => ['Connexions', 'bleu'],
    'compte'       => ['Comptes', 'or'],
    'categorie'    => ['Catégories', 'gris'],
    'structure'    => ['Structures', 'vert'],
    'actualite'    => ['Actualités', 'vert'],
    'consultation' => ['Consultations', 'bleu'],
    'moderation'   => ['Modération', 'or'],
    'document'     => ['Documents', 'gris'],
    'export'       => ['Exports', 'gris'],
    'assistant'    => ['Assistant IA', 'bleu'],
];

const AUDIT_ROLES = [
    'super_admin'       => 'Super administrateur',
    'agent_ministere'   => 'Agent du ministère',
    'point_focal'       => 'Point focal',
    'conseiller_membre' => 'Conseiller membre (rôle supprimé)', // libellé gardé pour les anciennes entrées du journal
];

/** Crée la table et ses protections si elles n'existent pas (même contenu que la migration). */
function audit_installer(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS journal_audit (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    foreach (['UPDATE' => 'modifié', 'DELETE' => 'supprimé'] as $operation => $participe) {
        $nom = 'journal_audit_non_' . strtolower($operation);
        $existe = $db->prepare("SELECT COUNT(*) FROM information_schema.TRIGGERS
                                WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = :nom");
        $existe->execute([':nom' => $nom]);
        if ((int) $existe->fetchColumn() === 0) {
            $db->exec("CREATE TRIGGER {$nom} BEFORE {$operation} ON journal_audit FOR EACH ROW
                       SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le journal d''audit ne peut pas être {$participe}.'");
        }
    }
}

/**
 * Enregistre une action dans le journal.
 * $options : cible_type, cible_id, cible_libelle, details (tableau), resultat ('succes'|'echec'),
 *            username (pour une tentative de connexion sans session).
 */
function journaliser(PDO $db, string $action, array $options = []): void
{
    $categorie = strstr($action, '.', true) ?: $action;
    $session = session_status() === PHP_SESSION_ACTIVE ? $_SESSION : [];
    $couper = static fn($v, int $max) => $v === null || $v === '' ? null : mb_substr((string) $v, 0, $max);

    $details = $options['details'] ?? null;
    $ligne = [
        ':id_utilisateur' => isset($session['user_id']) ? (int) $session['user_id'] : null,
        ':username'       => $couper($options['username'] ?? $session['username'] ?? null, 50),
        ':role'           => $couper($session['role'] ?? null, 30),
        ':categorie'      => $categorie,
        ':action'         => $action,
        ':resultat'       => ($options['resultat'] ?? 'succes') === 'echec' ? 'echec' : 'succes',
        ':cible_type'     => $couper($options['cible_type'] ?? null, 30),
        ':cible_id'       => $couper($options['cible_id'] ?? null, 50),
        ':cible_libelle'  => $couper($options['cible_libelle'] ?? null, 255),
        ':details'        => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
        ':ip'             => $couper($_SERVER['REMOTE_ADDR'] ?? null, 45),
        ':navigateur'     => $couper($_SERVER['HTTP_USER_AGENT'] ?? null, 255),
    ];
    $sql = "INSERT INTO journal_audit
                (id_utilisateur, username, role, categorie, action, resultat,
                 cible_type, cible_id, cible_libelle, details, ip, navigateur)
            VALUES (:id_utilisateur, :username, :role, :categorie, :action, :resultat,
                    :cible_type, :cible_id, :cible_libelle, :details, :ip, :navigateur)";

    try {
        try {
            $db->prepare($sql)->execute($ligne);
        } catch (PDOException $e) {
            // Table absente (migration pas encore passée) : on l'installe puis on réessaie.
            // Jamais pendant une transaction : CREATE TABLE la validerait implicitement.
            if ($e->getCode() !== '42S02' || $db->inTransaction()) {
                throw $e;
            }
            audit_installer($db);
            $db->prepare($sql)->execute($ligne);
        }
    } catch (Throwable $e) {
        error_log('Journal d\'audit — échec d\'enregistrement de « ' . $action . ' » : ' . $e->getMessage());
    }
}

/**
 * Compare deux tableaux [libellé => valeur] et retourne les champs modifiés,
 * au format attendu par 'details' : [libellé => ['avant' => ..., 'apres' => ...]].
 * $resumes : libellés des textes longs, pour lesquels on ne garde qu'un extrait.
 */
function audit_differences(array $avant, array $apres, array $resumes = []): array
{
    $normaliser = static fn($valeur): string => trim(preg_replace('/\s+/u', ' ', (string) ($valeur ?? '')));
    // Extrait de 80 caractères pris là où les deux versions commencent à différer,
    // suivi de la longueur totale : une modification en fin de texte reste visible.
    $extrait = static function (string $texte, int $debut): string {
        if ($texte === '') {
            return '';
        }
        $morceau = mb_substr($texte, $debut, 80);
        return ($debut > 0 ? '…' : '') . $morceau . ($debut + 80 < mb_strlen($texte) ? '…' : '')
            . ' (' . mb_strlen($texte) . ' car.)';
    };
    $differences = [];
    foreach ($apres as $libelle => $nouveau) {
        $ancien = $avant[$libelle] ?? null;
        if ((string) ($ancien ?? '') === (string) ($nouveau ?? '')) {
            continue;
        }
        if (in_array($libelle, $resumes, true)) {
            $a = $normaliser($ancien);
            $n = $normaliser($nouveau);
            $commun = 0;
            $max = min(mb_strlen($a), mb_strlen($n));
            while ($commun < $max && mb_substr($a, $commun, 1) === mb_substr($n, $commun, 1)) {
                $commun++;
            }
            $debut = max(0, $commun - 20);
            $differences[$libelle] = ['avant' => $extrait($a, $debut), 'apres' => $extrait($n, $debut)];
        } else {
            $differences[$libelle] = ['avant' => (string) ($ancien ?? ''), 'apres' => (string) ($nouveau ?? '')];
        }
    }
    return $differences;
}

/** Transforme la colonne details (JSON) en lignes de texte lisibles. */
function audit_details_lignes(?string $json): array
{
    $details = $json ? json_decode($json, true) : null;
    if (!is_array($details)) {
        return [];
    }
    $lignes = [];
    foreach ($details as $libelle => $valeur) {
        if (is_array($valeur) && array_key_exists('avant', $valeur) && array_key_exists('apres', $valeur)) {
            $avant = $valeur['avant'] === '' || $valeur['avant'] === null ? '(vide)' : $valeur['avant'];
            $apres = $valeur['apres'] === '' || $valeur['apres'] === null ? '(vide)' : $valeur['apres'];
            $lignes[] = $libelle . ' : ' . $avant . ' → ' . $apres;
        } elseif (is_array($valeur)) {
            $lignes[] = $libelle . ' : ' . implode(', ', array_map('strval', $valeur));
        } elseif (is_bool($valeur)) {
            $lignes[] = $libelle . ' : ' . ($valeur ? 'oui' : 'non');
        } else {
            $lignes[] = $libelle . ' : ' . $valeur;
        }
    }
    return $lignes;
}
