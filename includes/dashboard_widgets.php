<?php
// Petits blocs partagés par les tableaux de bord de l'espace professionnel :
// fil d'activité récente et date relative (« il y a 2 jours »).

if (!function_exists('il_y_a')) {
    // Date SQL -> texte relatif court, ex. « il y a 3 h », « hier », « il y a 5 j »
    function il_y_a(?string $dateSql): string
    {
        $t = $dateSql ? strtotime($dateSql) : false;
        if ($t === false) {
            return '';
        }
        $ecart = time() - $t;
        if ($ecart < 0) {
            return 'à venir';
        }
        if ($ecart < 3600) {
            return 'il y a ' . max(1, intdiv($ecart, 60)) . ' min';
        }
        if ($ecart < 86400) {
            return 'il y a ' . intdiv($ecart, 3600) . ' h';
        }
        $jours = intdiv($ecart, 86400);
        if ($jours === 1) {
            return 'hier';
        }
        if ($jours < 30) {
            return 'il y a ' . $jours . ' j';
        }
        $mois = intdiv($jours, 30);
        return $mois < 12 ? 'il y a ' . $mois . ' mois' : 'il y a ' . intdiv($jours, 365) . ' an(s)';
    }
}

if (!function_exists('activite_recente')) {
    /**
     * Derniers événements (actualités, documents, consultations, contributions).
     * $idStructure = null -> toute la plateforme (agent du ministère).
     * Les contributions non validées ne sont comptées que pour le ministère.
     */
    function activite_recente(PDO $db, ?int $idStructure, int $limite = 6): array
    {
        $params = [];
        $filtre = static function (string $colonne, string $cle) use ($idStructure, &$params): string {
            if ($idStructure === null) {
                return '';
            }
            $params[$cle] = $idStructure;
            return " WHERE $colonne = :$cle";
        };

        $sql = "SELECT 'actualite' AS type, titre AS libelle, date_publication AS quand FROM actualites" . $filtre('id_structure', 's1')
            . " UNION ALL SELECT 'document', nom_affichage, date_ajout FROM documents" . $filtre('id_structure', 's2')
            . " UNION ALL SELECT 'consultation', titre, date_ouverture FROM consultations" . $filtre('id_structure', 's3')
            . " UNION ALL SELECT 'contribution', co.titre, c.date_contribution
                 FROM contributions c JOIN consultations co ON co.id_consultation = c.id_consultation"
            . $filtre('co.id_structure', 's4')
            . " ORDER BY quand DESC LIMIT " . max(1, $limite);

        $requete = $db->prepare($sql);
        $requete->execute($params);
        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('afficher_activite')) {
    // Liste « Activité récente » (barre colorée à gauche, titre, date relative)
    function afficher_activite(array $evenements): void
    {
        $libelles = [
            'actualite' => 'Actualité publiée',
            'document' => 'Document ajouté',
            'consultation' => 'Consultation ouverte',
            'contribution' => 'Contribution reçue',
        ];
        if (!$evenements) {
            echo '<p class="cx-vide-mini">Aucune activité pour le moment.</p>';
            return;
        }
        echo '<ul class="cx-activite">';
        foreach ($evenements as $e) {
            echo '<li class="cx-activite-' . htmlspecialchars($e['type']) . '">'
                . '<span class="cx-activite-type">' . $libelles[$e['type']] . '</span>'
                . '<strong>' . htmlspecialchars((string) $e['libelle']) . '</strong>'
                . '<time datetime="' . htmlspecialchars((string) $e['quand']) . '">' . il_y_a($e['quand']) . '</time>'
                . '</li>';
        }
        echo '</ul>';
    }
}
