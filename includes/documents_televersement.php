<?php
// Téléversement et suppression de documents, partagés par :
//   - le point focal (documents de sa structure / de ses consultations),
//   - l'agent du ministère (documents des consultations),
//   - le conseiller membre (documents confidentiels de l'espace conseil).
// Le contrôle des droits reste à la charge de la page appelante.

require_once __DIR__ . '/verif_doc.php';
require_once __DIR__ . '/documents.php';
require_once __DIR__ . '/audit.php';

const DOSSIER_DOCUMENTS = __DIR__ . '/../uploads/documents/';

// Envoi plus gros que post_max_size : PHP vide $_POST et $_FILES sans autre erreur
function televersement_trop_volumineux() {
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && empty($_POST)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

/**
 * Vérifie le fichier envoyé, le range sous un nom aléatoire et l'enregistre en base.
 * Retourne un message d'erreur, ou null si tout s'est bien passé.
 */
function televerser_document(PDO $db, $fichier, $titre, $estPublic, $idStructure, $idConsultation, $idAuteur) {
    $titre = trim((string) $titre);

    if ($titre === '') {
        return "Le titre du document est obligatoire.";
    }
    if (mb_strlen($titre) > 225) {
        return "Le titre ne doit pas dépasser 225 caractères.";
    }
    if (!is_array($fichier) || !isset($fichier['error'])) {
        return "Aucun fichier n'a été envoyé.";
    }

    switch ($fichier['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return "Le fichier dépasse la taille autorisée.";
        case UPLOAD_ERR_PARTIAL:
            return "Le fichier n'a été que partiellement téléversé.";
        case UPLOAD_ERR_NO_FILE:
            return "Veuillez sélectionner un fichier.";
        default:
            return "Une erreur est survenue lors du téléversement.";
    }

    if (!fichier_est_valide($fichier['tmp_name'], $fichier['name'])) {
        return "Type de fichier non autorisé (PDF, Word ou texte uniquement).";
    }
    if (!is_dir(DOSSIER_DOCUMENTS)) {
        return "Le dossier de stockage des documents est introuvable.";
    }
    if (!is_writable(DOSSIER_DOCUMENTS)) {
        return "Le dossier de stockage n'est pas accessible en écriture.";
    }
    if (!is_uploaded_file($fichier['tmp_name'])) {
        return "Le fichier envoyé n'est pas valide.";
    }

    // Nom généré côté serveur : on ne garde jamais le nom d'origine sur le disque
    $extension = strtolower(pathinfo($fichier['name'], PATHINFO_EXTENSION));
    $nomFichierServeur = bin2hex(random_bytes(16)) . '.' . $extension;
    $cheminFichier = DOSSIER_DOCUMENTS . $nomFichierServeur;

    if (!move_uploaded_file($fichier['tmp_name'], $cheminFichier)) {
        return "Erreur lors du déplacement du fichier.";
    }

    try {
        $insert = $db->prepare(
            "INSERT INTO documents (nom_affichage, doc_url, est_public, id_structure, id_consultation, id_auteur)
             VALUES (:titre, :chemin, :est_public, :id_structure, :id_consultation, :id_auteur)"
        );
        $insert->execute([
            ':titre' => $titre,
            ':chemin' => $nomFichierServeur,
            ':est_public' => $estPublic ? 1 : 0,
            ':id_structure' => $idStructure,
            ':id_consultation' => $idConsultation,
            ':id_auteur' => $idAuteur,
        ]);
        journaliser($db, 'document.ajout', [
            'cible_type' => 'document', 'cible_id' => $db->lastInsertId(), 'cible_libelle' => $titre,
            'details' => array_filter([
                'Visibilité' => $estPublic ? 'Public' : 'Confidentiel',
                'Consultation n°' => $idConsultation,
                'Structure n°' => $idStructure,
                'Fichier d’origine' => mb_substr((string) $fichier['name'], 0, 120),
            ], static fn($v) => $v !== null && $v !== ''),
        ]);
    } catch (PDOException $e) {
        // Pas de fichier orphelin si l'insertion échoue
        if (is_file($cheminFichier)) {
            unlink($cheminFichier);
        }
        error_log("Erreur SQL lors de l'ajout d'un document : " . $e->getMessage());
        return "Impossible d'enregistrer le document. Veuillez réessayer.";
    }

    return null;
}

/**
 * Supprime un document (ligne en base puis fichier sur le disque).
 * $document doit venir de document_charger() ; les droits sont vérifiés par l'appelant.
 */
function supprimer_document(PDO $db, array $document) {
    $suppression = $db->prepare("DELETE FROM documents WHERE id_document = :id");
    $suppression->execute([':id' => $document['id_document']]);
    journaliser($db, 'document.suppression', [
        'cible_type' => 'document', 'cible_id' => $document['id_document'],
        'cible_libelle' => $document['nom_affichage'] ?? null,
        'details' => ['Visibilité' => (int) ($document['est_public'] ?? 0) === 1 ? 'Public' : 'Confidentiel'],
    ]);

    $chemin = document_chemin($document);
    if ($chemin !== null) {
        unlink($chemin);
    }
}
