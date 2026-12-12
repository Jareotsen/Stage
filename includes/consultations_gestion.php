<?php
// Logique de gestion des consultations, partagée par l'agent du ministère
// (consultations générales) et le point focal (consultations de sa structure).

require_once __DIR__ . '/consultation_helpers.php';
require_once __DIR__ . '/documents_televersement.php';
require_once __DIR__ . '/audit.php';

if (!function_exists('creer_consultation')) {
    /**
     * Crée une consultation ouverte.
     * $idStructure = null  -> consultation générale (créée par le ministère)
     * Retourne un message d'erreur, ou null si tout s'est bien passé.
     * En cas de succès, $idConsultation reçoit l'identifiant de la consultation créée.
     */
    function creer_consultation(PDO $db, string $titre, string $contenu, string $theme, string $dateFermeture, ?int $idStructure, int $idCreateur, ?int &$idConsultation = null): ?string
    {
        $titre = trim($titre);
        $contenu = trim($contenu);

        if (mb_strlen($titre) < 3 || mb_strlen($titre) > 255) {
            return "Le titre doit contenir entre 3 et 255 caractères.";
        }
        if (mb_strlen($contenu) < 10) {
            return "Le contenu doit contenir au moins 10 caractères.";
        }
        if (!isset(THEMES_CONSULTATION[$theme])) {
            return "Choisissez le thème de la consultation.";
        }

        // Date de fermeture facultative : format AAAA-MM-JJ, pas dans le passé
        $fermeture = null;
        if ($dateFermeture !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $dateFermeture);
            if (!$d || $d->format('Y-m-d') !== $dateFermeture) {
                return "La date de fermeture est invalide.";
            }
            if ($dateFermeture < date('Y-m-d')) {
                return "La date de fermeture ne peut pas être dans le passé.";
            }
            $fermeture = $dateFermeture . ' 23:59:59'; // ouverte jusqu'à la fin de ce jour
        }

        $insert = $db->prepare(
            "INSERT INTO consultations (id_structure, id_createur, titre, contenu, theme, date_fermeture, statut)
             VALUES (:id_structure, :id_createur, :titre, :contenu, :theme, :date_fermeture, 'ouverte')"
        );
        $insert->execute([
            ':id_structure' => $idStructure,
            ':id_createur' => $idCreateur,
            ':titre' => $titre,
            ':contenu' => $contenu,
            ':theme' => $theme,
            ':date_fermeture' => $fermeture,
        ]);
        $idConsultation = (int) $db->lastInsertId();

        $portee = 'Générale (ministère)';
        if ($idStructure !== null) {
            $nomStmt = $db->prepare("SELECT nom_struc FROM structure WHERE id_struc = :id");
            $nomStmt->execute([':id' => $idStructure]);
            $portee = $nomStmt->fetchColumn() ?: 'Structure n° ' . $idStructure;
        }
        journaliser($db, 'consultation.creation', [
            'cible_type' => 'consultation', 'cible_id' => $idConsultation, 'cible_libelle' => $titre,
            'details' => [
                'Portée' => $portee,
                'Thème' => THEMES_CONSULTATION[$theme] ?? $theme,
                'Fermeture prévue' => $fermeture ? date('d/m/Y', strtotime($fermeture)) : 'Non définie',
            ],
        ]);

        return null;
    }
}

if (!function_exists('joindre_documents_consultation')) {
    /**
     * Joint les fichiers d'un champ <input type="file" name="documents[]" multiple>
     * à une consultation. Ces documents sont toujours PUBLICS (visibles et
     * téléchargeables par tous les citoyens). Le titre affiché est le nom du fichier.
     * Retourne la liste des messages d'erreur (un par fichier refusé).
     */
    function joindre_documents_consultation(PDO $db, ?array $champ, int $idConsultation, ?int $idStructure, int $idAuteur): array
    {
        $erreurs = [];
        if (!$champ || !is_array($champ['name'] ?? null)) {
            return $erreurs;
        }

        foreach ($champ['name'] as $i => $nomOrigine) {
            // Ligne vide envoyée quand aucun fichier n'est choisi
            if ($champ['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $fichier = [
                'name' => $nomOrigine,
                'tmp_name' => $champ['tmp_name'][$i],
                'error' => $champ['error'][$i],
                'size' => $champ['size'][$i],
            ];
            $titre = mb_substr(trim(pathinfo($nomOrigine, PATHINFO_FILENAME)), 0, 225);
            if ($titre === '') {
                $titre = 'Document';
            }

            $erreur = televerser_document($db, $fichier, $titre, true, $idStructure, $idConsultation, $idAuteur);
            if ($erreur !== null) {
                $erreurs[] = $nomOrigine . ' : ' . rtrim($erreur, '.');
            }
        }

        return $erreurs;
    }
}

if (!function_exists('flash_consultation_publiee')) {
    // Message après création : succès, ou avertissement si des fichiers ont été refusés
    function flash_consultation_publiee(array $erreursDocuments): void
    {
        if (empty($erreursDocuments)) {
            definir_flash("Consultation publiée avec succès.");
        } else {
            definir_flash(
                "Consultation publiée, mais certains documents n'ont pas été ajoutés — "
                . implode(' ; ', $erreursDocuments)
                . ". Vous pouvez les ajouter depuis le lien « Documents ».",
                'warning'
            );
        }
    }
}

if (!function_exists('fermer_consultation')) {
    /**
     * Clôture une consultation encore ouverte.
     * $idStructure = null  -> pas de restriction (agent du ministère)
     * $idStructure = 12    -> uniquement si la consultation appartient à la structure 12
     *                         (un point focal ne peut pas fermer celle d'un autre)
     */
    function fermer_consultation(PDO $db, int $idConsultation, ?int $idStructure): bool
    {
        $sql = "UPDATE consultations
                SET statut = 'fermee', date_fermeture = NOW()
                WHERE id_consultation = :id AND statut = 'ouverte'";
        $params = [':id' => $idConsultation];

        if ($idStructure !== null) {
            $sql .= " AND id_structure = :id_structure";
            $params[':id_structure'] = $idStructure;
        }

        $maj = $db->prepare($sql);
        $maj->execute($params);
        $fermee = $maj->rowCount() === 1;

        if ($fermee) {
            $titreStmt = $db->prepare("SELECT titre FROM consultations WHERE id_consultation = :id");
            $titreStmt->execute([':id' => $idConsultation]);
            journaliser($db, 'consultation.cloture', [
                'cible_type' => 'consultation', 'cible_id' => $idConsultation,
                'cible_libelle' => $titreStmt->fetchColumn() ?: null,
            ]);
        }

        return $fermee;
    }
}