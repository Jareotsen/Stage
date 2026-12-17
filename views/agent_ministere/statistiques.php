<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/dates.php';
require_once '../../includes/consultation_helpers.php';
require_once '../../includes/citizen_email.php';
is_authenticated();

// Réservé à l'agent du ministère
if ($_SESSION['role'] !== 'agent_ministere') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}
/* =========================================================
   STATISTIQUES PAR CONSULTATION
   Sous-requêtes (et non des JOIN multiples) pour éviter que
   les lignes se multiplient et faussent les compteurs.
   ========================================================= */
$lignes = $db->query(
    "SELECT co.id_consultation, co.titre, co.statut, co.date_ouverture, co.date_fermeture,
            co.id_structure, s.nom_struc,
            (SELECT COUNT(*) FROM contributions c
              WHERE c.id_consultation = co.id_consultation) AS nb_total,
            (SELECT COUNT(*) FROM contributions c
              WHERE c.id_consultation = co.id_consultation AND c.statut = 'validee') AS nb_validees,
            (SELECT COUNT(*) FROM contributions c
              WHERE c.id_consultation = co.id_consultation AND c.statut = 'en_attente') AS nb_attente,
            (SELECT COUNT(*) FROM contributions c
              WHERE c.id_consultation = co.id_consultation AND c.statut = 'rejetee') AS nb_rejetees,
            (SELECT COUNT(DISTINCT c.email_contributeur) FROM contributions c
              WHERE c.id_consultation = co.id_consultation) AS nb_contributeurs,
            (SELECT COUNT(*) FROM votes v
               JOIN contributions c ON c.id_contribution = v.id_contribution
              WHERE c.id_consultation = co.id_consultation AND v.valeur_vote = 'pour') AS nb_pour,
            (SELECT COUNT(*) FROM votes v
               JOIN contributions c ON c.id_contribution = v.id_contribution
              WHERE c.id_consultation = co.id_consultation AND v.valeur_vote = 'contre') AS nb_contre
     FROM consultations co
     LEFT JOIN structure s ON s.id_struc = co.id_structure
     ORDER BY co.date_ouverture DESC"
)->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   INDICATEURS GLOBAUX
   ========================================================= */
$nbConsultations = count($lignes);
$nbOuvertes = 0;
$totalContributions = 0;
$totalVotes = 0;
foreach ($lignes as $l) {
    if (consultationEstOuverte($l)) {
        $nbOuvertes++;
    }
    $totalContributions += (int) $l['nb_total'];
    $totalVotes += (int) $l['nb_pour'] + (int) $l['nb_contre'];
}

// Personnes distinctes ayant contribué OU voté (UNION supprime les doublons d'email)
$nbParticipants = (int) $db->query(
    "SELECT COUNT(*) FROM (
        SELECT email_contributeur AS email FROM contributions
        UNION
        SELECT email_votant AS email FROM votes
     ) t"
)->fetchColumn();

$labelsDemographiques = [
    'genre' => ['femme' => 'Femme', 'homme' => 'Homme'],
    'age' => [
        'moins_18' => 'Moins de 18 ans',
        '18_24' => '18 à 24 ans',
        '25_34' => '25 à 34 ans',
        '35_44' => '35 à 44 ans',
        '45_54' => '45 à 54 ans',
        '55_plus' => '55 ans et plus',
    ],
    'secteur' => [
        'secteur_public' => 'Secteur public',
        'secteur_prive' => 'Secteur privé',
        'independant' => 'Travailleur indépendant',
        'etudiant' => 'Étudiant(e)',
        'sans_emploi' => 'Sans emploi',
        'autre' => 'Autre',
    ],
];
$requeteDemographique = static function (PDO $db, string $colonne, array $labels): array {
    $resultats = array_fill_keys(array_keys($labels), 0);
    $stmt = $db->query("SELECT {$colonne} AS categorie, COUNT(*) AS total FROM citoyens GROUP BY {$colonne}");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        if (array_key_exists($ligne['categorie'], $resultats)) {
            $resultats[$ligne['categorie']] = (int) $ligne['total'];
        }
    }
    return $resultats;
};
$donneesDemographiques = [
    'genre' => $requeteDemographique($db, 'genre', $labelsDemographiques['genre']),
    'age' => $requeteDemographique($db, 'tranche_age', $labelsDemographiques['age']),
    'secteur' => $requeteDemographique($db, 'secteur_activite', $labelsDemographiques['secteur']),
];

/* =========================================================
   ACTIVITÉ DANS LE TEMPS (contributions et votes par jour, cumulés)
   ========================================================= */
$compterParJour = static function (PDO $db, string $table, string $colonne): array {
    $resultats = [];
    $stmt = $db->query("SELECT DATE({$colonne}) AS jour, COUNT(*) AS total
                        FROM {$table} WHERE {$colonne} IS NOT NULL GROUP BY jour");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $resultats[$ligne['jour']] = (int) $ligne['total'];
    }
    return $resultats;
};
$contributionsParJour = $compterParJour($db, 'contributions', 'date_contribution');
$votesParJour = $compterParJour($db, 'votes', 'date_vote');

$activite = [];
$joursActivite = array_merge(array_keys($contributionsParJour), array_keys($votesParJour));
if ($joursActivite) {
    // Du premier jour d'activité (ou d'ouverture d'une consultation) jusqu'à aujourd'hui
    $debuts = $joursActivite;
    foreach ($lignes as $l) {
        if (!empty($l['date_ouverture'])) {
            $debuts[] = substr($l['date_ouverture'], 0, 10);
        }
    }
    $jour = new DateTimeImmutable(min($debuts));
    $fin = new DateTimeImmutable(max(date('Y-m-d'), max($joursActivite)));
    $parSemaine = $jour->diff($fin)->days > 90; // au-delà de 3 mois, un point par semaine

    $cumulContributions = 0;
    $cumulVotes = 0;
    while ($jour <= $fin) {
        $cle = $jour->format('Y-m-d');
        $periode = $parSemaine ? $jour->modify('monday this week')->format('Y-m-d') : $cle;
        if (!isset($activite[$periode])) {
            $activite[$periode] = ['date' => $periode, 'contributions' => 0, 'votes' => 0];
        }
        $activite[$periode]['contributions'] += $contributionsParJour[$cle] ?? 0;
        $activite[$periode]['votes'] += $votesParJour[$cle] ?? 0;
        $jour = $jour->modify('+1 day');
    }
    foreach ($activite as &$point) {
        $cumulContributions += $point['contributions'];
        $cumulVotes += $point['votes'];
        $point['cumul_contributions'] = $cumulContributions;
        $point['cumul_votes'] = $cumulVotes;
    }
    unset($point);
    $activite = array_values($activite);
}

/* =========================================================
   MODÉRATION ET AVIS PAR CONSULTATION (mêmes chiffres que le tableau)
   ========================================================= */
$consultationsAvecContributions = array_values(array_filter($lignes, static fn($l) => (int) $l['nb_total'] > 0));
$consultationsAvecVotes = array_values(array_filter($lignes, static fn($l) => (int) $l['nb_pour'] + (int) $l['nb_contre'] > 0));
$maxContributions = max(1, ...array_map(static fn($l) => (int) $l['nb_total'], $lignes ?: [['nb_total' => 0]]));
$maxVotesCote = max(1, ...array_map(static fn($l) => max((int) $l['nb_pour'], (int) $l['nb_contre']), $lignes ?: [['nb_pour' => 0, 'nb_contre' => 0]]));
$totauxModeration = ['validees' => 0, 'attente' => 0, 'rejetees' => 0];
$totalPour = 0;
$totalContre = 0;
foreach ($lignes as $l) {
    $totauxModeration['validees'] += (int) $l['nb_validees'];
    $totauxModeration['attente'] += (int) $l['nb_attente'];
    $totauxModeration['rejetees'] += (int) $l['nb_rejetees'];
    $totalPour += (int) $l['nb_pour'];
    $totalContre += (int) $l['nb_contre'];
}

// Diagramme en barres horizontales : une barre par catégorie, longueur proportionnelle
// à l'effectif (la plus grande remplit la piste), effectif et part du total affichés en bout de barre.
// $trier : true pour les catégories sans ordre naturel (secteur), false pour les ordonnées (âge).
$rendreGraphiqueBarres = static function (string $titre, array $labels, array $valeurs, bool $trier = false): string {
    $total = array_sum($valeurs);
    if ($total === 0) {
        return '<p class="st-chart-empty">Aucune donnée pour le moment.</p>';
    }
    if ($trier) {
        arsort($valeurs);
    }

    $maximum = max($valeurs);
    $html = '<ul class="st-barres" aria-label="' . htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') . '">';
    foreach ($valeurs as $cle => $valeur) {
        $etiquette = htmlspecialchars($labels[$cle], ENT_QUOTES, 'UTF-8');
        $pourcentage = (int) round($valeur * 100 / $total);
        $largeur = round($valeur * 100 / $maximum, 2);
        $html .= '<li class="st-barre-ligne' . ($valeur === 0 ? ' est-vide' : '') . '"'
            . ' title="' . $etiquette . ' : ' . $valeur . ' (' . $pourcentage . ' %)">'
            . '<span class="st-barre-libelle">' . $etiquette . '</span>'
            . '<span class="st-barre-piste" aria-hidden="true"><span class="st-barre-valeur" style="width: ' . $largeur . '%"></span></span>'
            . '<span class="st-barre-chiffre"><strong>' . $valeur . '</strong> <span>' . $pourcentage . ' %</span></span>'
            . '</li>';
    }
    return $html . '</ul>';
};

/* =========================================================
   EXPORT EXCEL (.xlsx) — avant toute sortie HTML
   Classeur mis en forme : Synthèse, Consultations, Profil des
   participants et Activité. ('csv' reste accepté pour les anciens liens.)
   ========================================================= */
if (in_array($_GET['export'] ?? '', ['xlsx', 'csv'], true)) {
    require_once '../../includes/classeur_xlsx.php';

    $institution = 'Ministère de la Réforme et des Relations avec les Institutions';
    $genereLe = 'Généré le ' . date('d/m/Y') . ' à ' . date('H\hi');
    $piedDePage = '&L&8' . $institution . '&C&8&A&R&8Page &P / &N';

    // Palette (reprend les couleurs de la plateforme)
    $bleu = '3A3FB0';
    $bleuFonce = '1F2366';
    $gris = '6B7280';
    $zebre = 'F4F5FB';

    $stTitre = ['gras' => true, 'taille' => 16, 'couleur' => $bleuFonce, 'valign' => 'center'];
    $stSousTitre = ['italique' => true, 'taille' => 9, 'couleur' => $gris];
    $stSection = ['gras' => true, 'taille' => 11, 'couleur' => $bleu, 'bordure' => 'bas', 'couleur_bordure' => $bleu];
    $stEntete = ['gras' => true, 'couleur' => 'FFFFFF', 'fond' => $bleu, 'bordure' => 'fine', 'couleur_bordure' => $bleu,
                 'align' => 'center', 'valign' => 'center', 'wrap' => true];
    $stTotal = ['gras' => true, 'fond' => 'E3E5F5', 'bordure' => 'haut', 'couleur_bordure' => $bleu];
    $cellule = static function (array $extra, bool $zebree) use ($zebre): array {
        return $extra + ['bordure' => 'fine'] + ($zebree ? ['fond' => $zebre] : []);
    };
    $date = static function (?string $sql): ?DateTimeImmutable {
        return empty($sql) ? null : (new DateTimeImmutable(substr($sql, 0, 10)));
    };

    // En-tête commun à chaque feuille : titre, institution, date de génération, ligne vide
    $entete = static function (FeuilleXlsx $f, string $titre, string $derniereColonne) use ($stTitre, $stSousTitre, $institution, $genereLe): void {
        $f->ligne([$titre], $stTitre, 28);
        $f->ligne([$institution], $stSousTitre, 14);
        $f->ligne(['Plateforme de consultation publique · ' . $genereLe], $stSousTitre, 14);
        $f->ligne([], [], 8);
        foreach ([1, 2, 3] as $n) {
            $f->fusionner("A{$n}:{$derniereColonne}{$n}");
        }
    };
    // Note de bas de feuille, fusionnée sur la largeur du tableau et renvoyée à la ligne
    $note = static function (FeuilleXlsx $f, string $texte, string $derniereColonne) use ($stSousTitre): void {
        $n = $f->ligne([['v' => $texte, 's' => $stSousTitre + ['wrap' => true, 'valign' => 'top']]], [], 26);
        $f->fusionner("A{$n}:{$derniereColonne}{$n}");
    };

    $classeur = new ClasseurXlsx('MRRI', 'Statistiques des consultations');

    /* ---------- Feuille 1 : Synthèse ---------- */
    $f = $classeur->feuille('Synthèse');
    $f->largeurs([46, 14, 14])->miseEnPage(false, '', $piedDePage);
    $entete($f, 'Statistiques des consultations', 'C');

    // Bloc indicateur / valeur (/ part en % du total). Sans part, la valeur occupe B:C.
    $bloc = static function (FeuilleXlsx $f, string $titre, array $lignesBloc, bool $avecPart)
        use ($stSection, $stEntete, $stTotal, $cellule): void {
        $f->ligne([$titre, '', ''], $stSection, 20);
        $n = $f->ligne(['Indicateur', 'Valeur', $avecPart ? 'Part' : ''], $stEntete, 20);
        if (!$avecPart) {
            $f->fusionner("B{$n}:C{$n}");
        }
        $premiere = $f->prochaineLigne();
        $derniere = $premiere + count($lignesBloc) - 1;
        foreach ($lignesBloc as $i => $ligneBloc) {
            [$libelle, $valeur] = $ligneBloc;
            $retrait = $ligneBloc[2] ?? null; // retrait > 1 : sous-indicateur (ex. « dont ouvertes »)
            $n = $f->prochaineLigne();
            $z = $i % 2 === 1;
            $f->ligne([
                ['v' => $libelle, 's' => $cellule(['retrait' => $retrait ?? 1] + ($retrait ? ['italique' => true] : []), $z)],
                ['v' => $valeur, 's' => $cellule(['format' => '#,##0', 'align' => $avecPart ? 'right' : 'center'], $z)],
                $avecPart
                    ? ['f' => "IF(SUM(B\${$premiere}:B\${$derniere})=0,\"–\",B{$n}/SUM(B\${$premiere}:B\${$derniere}))",
                       's' => $cellule(['format' => '0.0%', 'align' => 'right'], $z)]
                    : ['v' => null, 's' => $cellule([], $z)],
            ], [], 18);
            if (!$avecPart) {
                $f->fusionner("B{$n}:C{$n}");
            }
        }
        if ($avecPart) {
            $f->ligne([
                ['v' => 'Total', 's' => $stTotal + ['retrait' => 1]],
                ['f' => "SUM(B{$premiere}:B{$derniere})", 's' => $stTotal + ['format' => '#,##0', 'align' => 'right']],
                ['f' => "IF(B{$f->prochaineLigne()}=0,\"\",1)", 's' => $stTotal + ['format' => '0.0%', 'align' => 'right']],
            ], [], 18);
        }
        $f->ligne([], [], 10);
    };

    $bloc($f, 'Indicateurs clés', [
        ['Consultations', $nbConsultations],
        ['dont ouvertes', $nbOuvertes, 3],
        ['Contributions reçues', $totalContributions],
        ['Votes exprimés', $totalVotes],
        ['Participants uniques (contributeurs + votants)', $nbParticipants],
    ], false);
    $bloc($f, 'Modération des contributions', [
        ['Validées', $totauxModeration['validees']],
        ['En attente', $totauxModeration['attente']],
        ['Rejetées', $totauxModeration['rejetees']],
    ], true);
    $bloc($f, 'Avis des votants', [
        ['Pour', $totalPour],
        ['Contre', $totalContre],
    ], true);

    /* ---------- Feuille 2 : Détail par consultation ---------- */
    $f = $classeur->feuille('Consultations');
    $f->largeurs([46, 26, 12, 13, 13, 14, 11, 11, 11, 14, 11, 11, 11])
      ->miseEnPage(true, '', $piedDePage);
    $entete($f, 'Détail par consultation', 'M');

    $ligneEntete = $f->ligne(['Consultation', 'Portée', 'Statut', 'Ouverture', 'Fermeture', 'Contributions',
        'Validées', 'En attente', 'Rejetées', 'Contributeurs uniques', 'Votes pour', 'Votes contre', '% pour'],
        $stEntete, 32);
    $f->figer('B' . ($ligneEntete + 1))->repeterLignesImpression($ligneEntete, $ligneEntete);

    if (empty($lignes)) {
        $f->ligne([['v' => 'Aucune consultation pour le moment.', 's' => $stSousTitre]]);
    } else {
        $premiere = $ligneEntete + 1;
        foreach ($lignes as $i => $l) {
            $n = $f->prochaineLigne();
            $z = $i % 2 === 1;
            $ouverte = consultationEstOuverte($l);
            $nombre = static fn($v) => ['v' => (int) $v, 's' => $cellule(['format' => '#,##0', 'align' => 'right'], $z)];
            $f->ligne([
                ['v' => $l['titre'], 's' => $cellule(['gras' => true, 'wrap' => true, 'retrait' => 1], $z)],
                ['v' => empty($l['id_structure']) ? 'Générale' : $l['nom_struc'], 's' => $cellule(['wrap' => true], $z)],
                ['v' => $ouverte ? 'Ouverte' : 'Clôturée',
                 's' => $cellule(['gras' => true, 'align' => 'center', 'couleur' => $ouverte ? '1E7B45' : $gris], $z)],
                ['v' => $date($l['date_ouverture']), 's' => $cellule(['format' => 'dd/mm/yyyy', 'align' => 'center'], $z)],
                ['v' => $date($l['date_fermeture']), 's' => $cellule(['format' => 'dd/mm/yyyy', 'align' => 'center'], $z)],
                $nombre($l['nb_total']), $nombre($l['nb_validees']), $nombre($l['nb_attente']), $nombre($l['nb_rejetees']),
                $nombre($l['nb_contributeurs']), $nombre($l['nb_pour']), $nombre($l['nb_contre']),
                ['f' => "IF(K{$n}+L{$n}=0,\"–\",K{$n}/(K{$n}+L{$n}))",
                 's' => $cellule(['format' => '0%', 'align' => 'right'], $z)],
            ], [], 30);
        }
        $derniere = $f->prochaineLigne() - 1;
        $f->filtrer("A{$ligneEntete}:M{$derniere}");

        // Totaux : SOUS.TOTAL ne compte que les lignes visibles quand un filtre est actif
        $n = $f->prochaineLigne();
        $totaux = [['v' => 'Total (lignes visibles)', 's' => $stTotal + ['retrait' => 1]]];
        foreach (['B', 'C', 'D', 'E'] as $_) {
            $totaux[] = ['v' => null, 's' => $stTotal];
        }
        foreach (['F', 'G', 'H', 'I', 'J', 'K', 'L'] as $col) {
            $totaux[] = ['f' => "SUBTOTAL(109,{$col}{$premiere}:{$col}{$derniere})",
                         's' => $stTotal + ['format' => '#,##0', 'align' => 'right']];
        }
        $totaux[] = ['f' => "IF(K{$n}+L{$n}=0,\"–\",K{$n}/(K{$n}+L{$n}))", 's' => $stTotal + ['format' => '0%', 'align' => 'right']];
        $f->ligne($totaux, [], 22);
        $f->ligne([], [], 8);
        $note($f, 'Contributeurs uniques : adresses email distinctes par consultation. % pour = votes pour / votes exprimés. Les totaux suivent les filtres appliqués.', 'M');
    }

    /* ---------- Feuille 3 : Profil des participants ---------- */
    $f = $classeur->feuille('Profil des participants');
    $f->largeurs([32, 14, 12])->miseEnPage(false, '', $piedDePage);
    $entete($f, 'Profil des participants', 'C');

    foreach ([
        'genre' => 'Répartition par genre',
        'age' => 'Répartition par tranche d’âge',
        'secteur' => 'Répartition par secteur d’activité',
    ] as $cle => $titre) {
        $valeurs = $donneesDemographiques[$cle];
        if ($cle === 'secteur') {
            arsort($valeurs);
        }
        $f->ligne([$titre, '', ''], $stSection, 20);
        $f->ligne(['Catégorie', 'Effectif', 'Part'], $stEntete, 20);
        $premiere = $f->prochaineLigne();
        $derniere = $premiere + count($valeurs) - 1;
        $i = 0;
        foreach ($valeurs as $code => $valeur) {
            $n = $f->prochaineLigne();
            $z = $i++ % 2 === 1;
            $f->ligne([
                ['v' => $labelsDemographiques[$cle][$code], 's' => $cellule(['retrait' => 1], $z)],
                ['v' => $valeur, 's' => $cellule(['format' => '#,##0', 'align' => 'right'], $z)],
                ['f' => "IF(SUM(B\${$premiere}:B\${$derniere})=0,\"–\",B{$n}/SUM(B\${$premiere}:B\${$derniere}))",
                 's' => $cellule(['format' => '0.0%', 'align' => 'right'], $z)],
            ], [], 18);
        }
        $f->ligne([
            ['v' => 'Total', 's' => $stTotal + ['retrait' => 1]],
            ['f' => "SUM(B{$premiere}:B{$derniere})", 's' => $stTotal + ['format' => '#,##0', 'align' => 'right']],
            ['f' => "IF(B{$f->prochaineLigne()}=0,\"–\",1)", 's' => $stTotal + ['format' => '0.0%', 'align' => 'right']],
        ], [], 18);
        $f->ligne([], [], 10);
    }
    $note($f, 'Participants ayant accepté l’utilisation statistique de leur profil. Données agrégées, aucune information individuelle.', 'C');

    /* ---------- Feuille 4 : Activité dans le temps ---------- */
    $f = $classeur->feuille('Activité');
    $f->largeurs([16, 15, 12, 18, 14])->miseEnPage(false, '', $piedDePage);
    $entete($f, 'Participation dans le temps', 'E');
    $ligneEntete = $f->ligne([!empty($activite) && $parSemaine ? 'Semaine du' : 'Date', 'Contributions', 'Votes',
        'Cumul contributions', 'Cumul votes'], $stEntete, 32);
    $f->figer('A' . ($ligneEntete + 1))->repeterLignesImpression($ligneEntete, $ligneEntete);

    $actifs = array_values(array_filter($activite, static fn($p) => $p['contributions'] + $p['votes'] > 0));
    if (!$actifs) {
        $f->ligne([['v' => 'Aucune contribution ni aucun vote pour le moment.', 's' => $stSousTitre]]);
    } else {
        foreach ($actifs as $i => $p) {
            $z = $i % 2 === 1;
            $f->ligne([
                ['v' => $date($p['date']), 's' => $cellule(['format' => 'dd/mm/yyyy', 'align' => 'center'], $z)],
                ['v' => $p['contributions'], 's' => $cellule(['format' => '#,##0', 'align' => 'right'], $z)],
                ['v' => $p['votes'], 's' => $cellule(['format' => '#,##0', 'align' => 'right'], $z)],
                ['v' => $p['cumul_contributions'], 's' => $cellule(['format' => '#,##0', 'align' => 'right', 'couleur' => $gris], $z)],
                ['v' => $p['cumul_votes'], 's' => $cellule(['format' => '#,##0', 'align' => 'right', 'couleur' => $gris], $z)],
            ], [], 18);
        }
        $f->filtrer('A' . $ligneEntete . ':E' . ($f->prochaineLigne() - 1));
    }

    require_once '../../includes/audit.php';
    journaliser($db, 'export.statistiques', [
        'cible_libelle' => 'Statistiques des consultations',
        'details' => ['Format' => 'Excel (.xlsx)', 'Consultations exportées' => count($lignes)],
    ]);
    $classeur->envoyer('statistiques_consultations_' . date('Ymd') . '.xlsx');
    exit();
}

/* =========================================================
   EXPORT PDF — avant toute sortie HTML
   Mêmes données que le classeur Excel : synthèse, détail par
   consultation, profil des participants et activité.
   ========================================================= */
if (($_GET['export'] ?? '') === 'pdf') {
    require_once '../../includes/export_pdf.php';

    $entier = static fn($n): string => number_format((int) $n, 0, ',', ' ');
    $part = static fn(int $n, int $total): string => $total > 0 ? number_format(100 * $n / $total, 1, ',', ' ') . ' %' : '–';
    $dateFr = static fn(?string $sql): string => empty($sql) ? '—' : date('d/m/Y', strtotime($sql));

    // Tableau « libellé / valeur / part » avec barre proportionnelle
    $tableauRepartition = static function (string $titreColonne, array $valeurs) use ($entier, $part): string {
        $total = array_sum($valeurs);
        $max = max(1, ...array_values($valeurs ?: [0]));
        $html = '<table><thead><tr><th style="width:38%">' . pdf_h($titreColonne) . '</th><th class="d" style="width:12%">Effectif</th>'
            . '<th class="d" style="width:12%">Part</th><th></th></tr></thead><tbody>';
        foreach ($valeurs as $libelle => $valeur) {
            $largeur = max(1, (int) round(100 * $valeur / $max));
            $html .= '<tr><td>' . pdf_h($libelle) . '</td><td class="d">' . $entier($valeur) . '</td><td class="d">' . $part($valeur, $total) . '</td>'
                . '<td>' . ($valeur > 0 ? '<div class="barre" style="width:' . $largeur . '%"></div>' : '') . '</td></tr>';
        }
        $html .= '<tr class="total"><td>Total</td><td class="d">' . $entier($total) . '</td><td class="d">' . ($total > 0 ? '100,0 %' : '–') . '</td><td></td></tr>';
        return $html . '</tbody></table>';
    };

    /* ---------- Synthèse ---------- */
    $corps = '<table class="kpis"><tr>';
    foreach ([
        ['Consultations', $nbConsultations, $nbOuvertes . ' ouverte' . ($nbOuvertes > 1 ? 's' : '')],
        ['Contributions reçues', $totalContributions, ''],
        ['Votes exprimés', $totalVotes, ''],
        ['Participants uniques', $nbParticipants, 'contributeurs + votants'],
        ['En attente de modération', $totauxModeration['attente'], ''],
    ] as [$libelle, $valeur, $precision]) {
        $corps .= '<td><div class="val">' . $entier($valeur) . '</div><div class="lib">' . pdf_h($libelle)
            . ($precision !== '' ? '<br>' . pdf_h($precision) : '') . '</div></td>';
    }
    $corps .= '</tr></table>';

    $corps .= '<h2>Modération des contributions</h2>' . $tableauRepartition('Statut', [
        'Validées' => $totauxModeration['validees'],
        'En attente' => $totauxModeration['attente'],
        'Rejetées' => $totauxModeration['rejetees'],
    ]);
    $corps .= '<h2>Avis des votants</h2>' . $tableauRepartition('Vote', ['Pour' => $totalPour, 'Contre' => $totalContre]);

    /* ---------- Détail par consultation ---------- */
    $corps .= '<h2 class="saut">Détail par consultation</h2>';
    if (!$lignes) {
        $corps .= '<p class="muet">Aucune consultation pour le moment.</p>';
    } else {
        $corps .= '<table><thead><tr><th>Consultation</th><th style="width:14%">Portée</th><th class="c" style="width:7%">Statut</th>'
            . '<th class="c" style="width:8%">Ouverture</th><th class="c" style="width:8%">Fermeture</th>'
            . '<th class="d" style="width:6%">Contrib.</th><th class="d" style="width:6%">Validées</th><th class="d" style="width:6%">Attente</th>'
            . '<th class="d" style="width:6%">Rejetées</th><th class="d" style="width:6%">Pour</th><th class="d" style="width:6%">Contre</th>'
            . '<th class="d" style="width:6%">% pour</th></tr></thead><tbody>';
        $somme = array_fill_keys(['nb_total', 'nb_validees', 'nb_attente', 'nb_rejetees', 'nb_pour', 'nb_contre'], 0);
        foreach ($lignes as $l) {
            $ouverte = consultationEstOuverte($l);
            foreach ($somme as $cle => $_) {
                $somme[$cle] += (int) $l[$cle];
            }
            $exprimes = (int) $l['nb_pour'] + (int) $l['nb_contre'];
            $corps .= '<tr><td class="gras">' . pdf_h($l['titre']) . '</td>'
                . '<td>' . pdf_h(empty($l['id_structure']) ? 'Générale' : $l['nom_struc']) . '</td>'
                . '<td class="c ' . ($ouverte ? 'vert' : 'muet') . '">' . ($ouverte ? 'Ouverte' : 'Clôturée') . '</td>'
                . '<td class="c">' . $dateFr($l['date_ouverture']) . '</td><td class="c">' . $dateFr($l['date_fermeture']) . '</td>'
                . '<td class="d">' . $entier($l['nb_total']) . '</td><td class="d">' . $entier($l['nb_validees']) . '</td>'
                . '<td class="d">' . $entier($l['nb_attente']) . '</td><td class="d">' . $entier($l['nb_rejetees']) . '</td>'
                . '<td class="d">' . $entier($l['nb_pour']) . '</td><td class="d">' . $entier($l['nb_contre']) . '</td>'
                . '<td class="d">' . ($exprimes > 0 ? round(100 * $l['nb_pour'] / $exprimes) . ' %' : '–') . '</td></tr>';
        }
        $exprimes = $somme['nb_pour'] + $somme['nb_contre'];
        $corps .= '<tr class="total"><td colspan="5">Total</td>';
        foreach ($somme as $valeur) {
            $corps .= '<td class="d">' . $entier($valeur) . '</td>';
        }
        $corps .= '<td class="d">' . ($exprimes > 0 ? round(100 * $somme['nb_pour'] / $exprimes) . ' %' : '–') . '</td></tr></tbody></table>';
        $corps .= '<p class="note">% pour = votes pour / votes exprimés.</p>';
    }

    /* ---------- Profil des participants ---------- */
    $corps .= '<h2 class="saut">Profil des participants</h2>';
    foreach (['genre' => 'Genre', 'age' => 'Tranche d’âge', 'secteur' => 'Secteur d’activité'] as $cle => $titre) {
        $valeurs = [];
        foreach ($donneesDemographiques[$cle] as $code => $valeur) {
            $valeurs[$labelsDemographiques[$cle][$code]] = (int) $valeur;
        }
        if ($cle === 'secteur') {
            arsort($valeurs);
        }
        $corps .= $tableauRepartition($titre, $valeurs);
    }
    $corps .= '<p class="note">Participants ayant accepté l’utilisation statistique de leur profil. Données agrégées, aucune information individuelle.</p>';

    /* ---------- Activité ---------- */
    $actifs = array_values(array_filter($activite, static fn($p) => $p['contributions'] + $p['votes'] > 0));
    $corps .= '<h2>Participation dans le temps</h2>';
    if (!$actifs) {
        $corps .= '<p class="muet">Aucune contribution ni aucun vote pour le moment.</p>';
    } else {
        $corps .= '<table><thead><tr><th>' . (!empty($parSemaine) ? 'Semaine du' : 'Date') . '</th><th class="d">Contributions</th><th class="d">Votes</th>'
            . '<th class="d">Cumul contributions</th><th class="d">Cumul votes</th></tr></thead><tbody>';
        foreach ($actifs as $p) {
            $corps .= '<tr><td>' . $dateFr($p['date']) . '</td><td class="d">' . $entier($p['contributions']) . '</td><td class="d">' . $entier($p['votes']) . '</td>'
                . '<td class="d muet">' . $entier($p['cumul_contributions']) . '</td><td class="d muet">' . $entier($p['cumul_votes']) . '</td></tr>';
        }
        $corps .= '</tbody></table>';
    }

    require_once '../../includes/audit.php';
    journaliser($db, 'export.statistiques', [
        'cible_libelle' => 'Statistiques des consultations',
        'details' => ['Format' => 'PDF', 'Consultations exportées' => count($lignes)],
    ]);
    envoyer_pdf('Statistiques des consultations', '', $corps, 'statistiques_consultations_' . date('Ymd') . '.pdf', true);
    exit();
}

require '../../includes/header_dashboard.php';
?>

<div class="mrri-dashboard dashboard-agent">

    <?php $pageActive = 'statistiques'; require '../../includes/sidebar_agent.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Statistiques</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar">AM</div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name">Agent du ministère</div>
                    <div class="mrri-user-role">Accès lecture étendue</div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb">Espace professionnel / <span class="active">Statistiques</span></div>
                    <h1 class="mrri-page-title">Statistiques des consultations</h1>
                    <p class="mrri-page-description">Participation et résultats, consultation par consultation.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="statistiques.php?export=xlsx" class="mrri-btn mrri-btn-primary"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Exporter en Excel</a>
                    <a href="statistiques.php?export=pdf" class="mrri-btn mrri-btn-outline"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Exporter en PDF</a>
                </div>
            </div>

            <div class="st-kpis">
                <div class="st-kpi">
                    <div class="lib">Consultations</div>
                    <div class="val"><?= $nbConsultations ?></div>
                    <div class="lib"><?= $nbOuvertes ?> ouverte(s)</div>
                </div>
                <div class="st-kpi">
                    <div class="lib">Contributions</div>
                    <div class="val"><?= $totalContributions ?></div>
                </div>
                <div class="st-kpi">
                    <div class="lib">Votes</div>
                    <div class="val"><?= $totalVotes ?></div>
                </div>
                <div class="st-kpi">
                    <div class="lib">Participants uniques</div>
                    <div class="val"><?= $nbParticipants ?></div>
                    <div class="lib">contributeurs + votants</div>
                </div>
            </div>

            <section class="st-demographics" aria-labelledby="st-activite-title">
                <div class="mrri-page-header">
                    <div>
                        <h2 class="mrri-panel-title" id="st-activite-title">Activité des consultations</h2>
                        <p class="mrri-page-description">Évolution de la participation, état de la modération et avis exprimés par les votants.</p>
                    </div>
                </div>

                <!-- ===== Participation dans le temps ===== -->
                <article class="mrri-panel st-chart-card st-chart-large">
                    <div class="mrri-panel-header st-chart-header">
                        <div>
                            <h3 class="mrri-panel-title">Participation dans le temps</h3>
                            <?php $libellePeriode = !empty($activite) && $parSemaine ? 'semaine' : 'jour'; ?>
                            <p class="st-chart-sous-titre" id="st-courbe-sous-titre"
                               data-jour="Nombre de contributions et de votes par <?= $libellePeriode ?>"
                               data-cumul="Total cumulé depuis l’ouverture des consultations">Nombre de contributions et de votes par <?= $libellePeriode ?></p>
                        </div>
                        <?php if (!empty($activite)): ?>
                            <div class="st-chart-outils">
                                <ul class="st-legende" aria-label="Légende">
                                    <li><span class="st-pastille st-c-contributions st-pastille-ligne"></span>Contributions <strong><?= $totalContributions ?></strong></li>
                                    <li><span class="st-pastille st-c-votes st-pastille-ligne"></span>Votes <strong><?= $totalVotes ?></strong></li>
                                </ul>
                                <div class="st-bascule" role="group" aria-label="Mode d’affichage de la courbe">
                                    <button type="button" data-mode="jour" aria-pressed="true">Par <?= $libellePeriode ?></button>
                                    <button type="button" data-mode="cumul" aria-pressed="false">Cumulé</button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="mrri-panel-body">
                        <?php if (empty($activite)): ?>
                            <p class="st-chart-empty">Aucune contribution ni aucun vote pour le moment.</p>
                        <?php else: ?>
                            <div class="st-courbe" id="st-courbe-activite" tabindex="0"
                                 role="img" aria-label="Participation dans le temps : <?= $totalContributions ?> contributions et <?= $totalVotes ?> votes au total. Flèches gauche et droite pour parcourir les dates.">
                                <div class="st-infobulle" hidden></div>
                            </div>
                            <script type="application/json" id="st-donnees-activite"><?= json_encode($activite, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
                            <details class="st-donnees">
                                <summary>Voir les données</summary>
                                <div class="st-table-wrap">
                                <table class="st-table st-table-donnees">
                                    <thead>
                                        <tr>
                                            <th><?= $parSemaine ? 'Semaine du' : 'Date' ?></th>
                                            <th class="num">Contributions</th>
                                            <th class="num">Votes</th>
                                            <th class="num">Cumul contributions</th>
                                            <th class="num">Cumul votes</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($activite as $point): ?>
                                            <?php if ($point['contributions'] + $point['votes'] === 0) { continue; } ?>
                                            <tr>
                                                <td><?= formaterDateFr($point['date']) ?></td>
                                                <td class="num"><?= $point['contributions'] ?></td>
                                                <td class="num"><?= $point['votes'] ?></td>
                                                <td class="num"><?= $point['cumul_contributions'] ?></td>
                                                <td class="num"><?= $point['cumul_votes'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                </div>
                            </details>
                        <?php endif; ?>
                    </div>
                </article>

                <div class="st-chart-grid st-chart-grid-2">

                    <!-- ===== Modération par consultation ===== -->
                    <article class="mrri-panel st-chart-card">
                        <div class="mrri-panel-header st-chart-header st-chart-header-colonne">
                            <h3 class="mrri-panel-title">Modération des contributions</h3>
                            <ul class="st-legende" aria-label="Légende">
                                <li><span class="st-pastille st-c-validee"></span><i class="bi bi-check-circle" aria-hidden="true"></i>Validées <strong><?= $totauxModeration['validees'] ?></strong></li>
                                <li><span class="st-pastille st-c-attente"></span><i class="bi bi-hourglass-split" aria-hidden="true"></i>En attente <strong><?= $totauxModeration['attente'] ?></strong></li>
                                <li><span class="st-pastille st-c-rejetee"></span><i class="bi bi-x-circle" aria-hidden="true"></i>Rejetées <strong><?= $totauxModeration['rejetees'] ?></strong></li>
                            </ul>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (empty($consultationsAvecContributions)): ?>
                                <p class="st-chart-empty">Aucune contribution pour le moment.</p>
                            <?php else: ?>
                                <ul class="st-lignes">
                                    <?php foreach ($consultationsAvecContributions as $l): ?>
                                        <?php
                                            $segments = [
                                                'validee' => ['Validées', (int) $l['nb_validees']],
                                                'attente' => ['En attente', (int) $l['nb_attente']],
                                                'rejetee' => ['Rejetées', (int) $l['nb_rejetees']],
                                            ];
                                            $titre = htmlspecialchars($l['titre'], ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <li class="st-ligne">
                                            <div class="st-ligne-tete">
                                                <span class="st-ligne-titre" title="<?= $titre ?>"><?= $titre ?></span>
                                                <span class="st-ligne-total"><strong><?= (int) $l['nb_total'] ?></strong> contribution<?= (int) $l['nb_total'] > 1 ? 's' : '' ?></span>
                                            </div>
                                            <div class="st-pile" style="width: <?= round((int) $l['nb_total'] * 100 / $maxContributions, 2) ?>%">
                                                <?php foreach ($segments as $classe => [$libelle, $nombre]): ?>
                                                    <?php if ($nombre > 0): ?>
                                                        <span class="st-segment st-c-<?= $classe ?>" style="flex-grow: <?= $nombre ?>"
                                                              title="<?= $libelle ?> : <?= $nombre ?>"></span>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php $sansContribution = count($lignes) - count($consultationsAvecContributions); ?>
                                <?php if ($sansContribution > 0): ?>
                                    <p class="st-chart-note"><?= $sansContribution ?> consultation<?= $sansContribution > 1 ? 's' : '' ?> sans contribution non affichée<?= $sansContribution > 1 ? 's' : '' ?>.</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </article>

                    <!-- ===== Avis des votants par consultation ===== -->
                    <article class="mrri-panel st-chart-card">
                        <div class="mrri-panel-header st-chart-header st-chart-header-colonne">
                            <h3 class="mrri-panel-title">Avis des votants</h3>
                            <ul class="st-legende" aria-label="Légende">
                                <li><span class="st-pastille st-c-contre"></span><i class="bi bi-hand-thumbs-down" aria-hidden="true"></i>Contre <strong><?= $totalContre ?></strong></li>
                                <li><span class="st-pastille st-c-pour"></span><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i>Pour <strong><?= $totalPour ?></strong></li>
                            </ul>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (empty($consultationsAvecVotes)): ?>
                                <p class="st-chart-empty">Aucun vote pour le moment.</p>
                            <?php else: ?>
                                <ul class="st-lignes">
                                    <?php foreach ($consultationsAvecVotes as $l): ?>
                                        <?php
                                            $nbPour = (int) $l['nb_pour'];
                                            $nbContre = (int) $l['nb_contre'];
                                            $pctPour = (int) round($nbPour * 100 / ($nbPour + $nbContre));
                                            $titre = htmlspecialchars($l['titre'], ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <li class="st-ligne">
                                            <div class="st-ligne-tete">
                                                <span class="st-ligne-titre" title="<?= $titre ?>"><?= $titre ?></span>
                                                <span class="st-ligne-total"><strong><?= $pctPour ?> %</strong> pour</span>
                                            </div>
                                            <div class="st-divergent" title="<?= $nbContre ?> contre · <?= $nbPour ?> pour">
                                                <span class="st-cote st-cote-contre"><span class="st-segment st-c-contre" data-nb="<?= $nbContre ?>" style="width: <?= round($nbContre * 100 / $maxVotesCote, 2) ?>%"></span></span>
                                                <span class="st-cote st-cote-pour"><span class="st-segment st-c-pour" data-nb="<?= $nbPour ?>" style="width: <?= round($nbPour * 100 / $maxVotesCote, 2) ?>%"></span></span>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php $sansVote = count($lignes) - count($consultationsAvecVotes); ?>
                                <?php if ($sansVote > 0): ?>
                                    <p class="st-chart-note"><?= $sansVote ?> consultation<?= $sansVote > 1 ? 's' : '' ?> sans vote non affichée<?= $sansVote > 1 ? 's' : '' ?>.</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </article>

                </div>
                <p class="st-chart-note">Le détail chiffré de chaque consultation figure dans le tableau en bas de page.</p>
            </section>

            <section class="st-demographics" aria-labelledby="st-demographics-title">
                <div class="mrri-page-header">
                    <div>
                        <h2 class="mrri-panel-title" id="st-demographics-title">Profil des participants</h2>
                        <p class="mrri-page-description">Répartition des participants ayant accepté l’utilisation statistique de leur profil. Données agrégées, aucune information individuelle.</p>
                    </div>
                </div>
                <div class="st-chart-grid">
                    <?php foreach ([
                        'genre' => ['Répartition par genre', false],
                        'age' => ['Répartition par tranche d’âge', false],
                        'secteur' => ['Répartition par secteur d’activité', true],
                    ] as $cle => [$titre, $trier]): ?>
                        <?php $effectif = array_sum($donneesDemographiques[$cle]); ?>
                        <article class="mrri-panel st-chart-card st-chart-<?= $cle ?>">
                            <div class="mrri-panel-header st-chart-header">
                                <h3 class="mrri-panel-title"><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?></h3>
                                <span class="st-chart-effectif"><?= $effectif ?> participant<?= $effectif > 1 ? 's' : '' ?></span>
                            </div>
                            <div class="mrri-panel-body">
                                <?= $rendreGraphiqueBarres($titre, $labelsDemographiques[$cle], $donneesDemographiques[$cle], $trier) ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="st-chart-note">
                    Pourcentages calculés sur l’effectif de chaque graphique.
                    <?= VERIFICATION_EMAIL_CITOYEN
                        ? 'Seuls les profils dont l’adresse email a été vérifiée sont comptés.'
                        : 'Les adresses email ne sont pas vérifiées pour le moment : un même citoyen peut apparaître sous plusieurs adresses.' ?>
                </p>
            </section>

            <div class="mrri-panel">
                <div class="mrri-panel-header">
                    <h2 class="mrri-panel-title">Détail par consultation</h2>
                </div>
                <div class="mrri-panel-body st-table-wrap">
                    <?php if (empty($lignes)): ?>
                        <p class="mrri-page-description">Aucune consultation pour le moment.</p>
                    <?php else: ?>
                        <table class="st-table">
                            <thead>
                                <tr>
                                    <th>Consultation</th>
                                    <th>Statut</th>
                                    <th class="num">Contributions</th>
                                    <th class="num">Validées</th>
                                    <th class="num">En attente</th>
                                    <th class="num">Rejetées</th>
                                    <th class="num">Contributeurs</th>
                                    <th>Votes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lignes as $l): ?>
                                    <?php
                                        $estGenerale = empty($l['id_structure']);
                                        $nbPour = (int) $l['nb_pour'];
                                        $nbContre = (int) $l['nb_contre'];
                                        $totalVotesLigne = $nbPour + $nbContre;
                                        $pctPour = $totalVotesLigne > 0 ? round($nbPour * 100 / $totalVotesLigne) : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($l['titre']) ?></strong><br>
                                            <span class="st-badge <?= $estGenerale ? 'generale' : 'structure' ?>">
                                                <?= $estGenerale ? 'Générale' : htmlspecialchars($l['nom_struc']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php $ouverte = consultationEstOuverte($l); ?>
                                            <span class="st-badge <?= $ouverte ? 'ouverte' : 'cloturee' ?>">
                                                <?= $ouverte ? 'Ouverte' : 'Clôturée' ?>
                                            </span>
                                        </td>
                                        <td class="num"><?= (int) $l['nb_total'] ?></td>
                                        <td class="num"><?= (int) $l['nb_validees'] ?></td>
                                        <td class="num"><?= (int) $l['nb_attente'] ?></td>
                                        <td class="num"><?= (int) $l['nb_rejetees'] ?></td>
                                        <td class="num"><?= (int) $l['nb_contributeurs'] ?></td>
                                        <td>
                                            <?php if ($totalVotesLigne > 0): ?>
                                                <div class="st-barre" title="<?= $pctPour ?> % pour">
                                                    <div class="pour" style="width: <?= $pctPour ?>%"></div>
                                                    <div class="contre" style="width: <?= 100 - $pctPour ?>%"></div>
                                                </div>
                                                <div class="st-score"><?= $nbPour ?> pour · <?= $nbContre ?> contre</div>
                                            <?php else: ?>
                                                <span class="st-score">Aucun vote</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

        </section>
    </main>
</div>

<script>
// Courbes « Participation dans le temps » (par jour ou cumulées) : dessinées à la largeur
// réelle du conteneur (texte net), avec repère vertical + infobulle au survol et au clavier.
(function () {
    var conteneur = document.getElementById('st-courbe-activite');
    var source = document.getElementById('st-donnees-activite');
    if (!conteneur || !source) { return; }

    var points = JSON.parse(source.textContent);
    var infobulle = conteneur.querySelector('.st-infobulle');
    var sousTitre = document.getElementById('st-courbe-sous-titre');
    var NS = 'http://www.w3.org/2000/svg';
    var series = [
        { jour: 'contributions', cumul: 'cumul_contributions', libelle: 'Contributions', classe: 'st-c-contributions', couleur: '#3a3fb0' },
        { jour: 'votes', cumul: 'cumul_votes', libelle: 'Votes', classe: 'st-c-votes', couleur: '#e8211d' }
    ];
    var mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    var mode = 'jour';
    var indexActif = null;
    var geometrie = null;

    function valeur(p, s) { return mode === 'cumul' ? p[s.cumul] : p[s.jour]; }

    function dateCourte(iso) {
        var p = iso.split('-');
        return parseInt(p[2], 10) + ' ' + mois[parseInt(p[1], 10) - 1];
    }

    // Échelle verticale : pas entier « rond » pour 5 graduations environ (max 7 -> pas 2, axe 0-8)
    function echelle(maximum) {
        var brut = Math.max(1, maximum / 5);
        var puissance = Math.pow(10, Math.floor(Math.log10(brut)));
        var etapes = [1, 2, 2.5, 5, 10];
        var pas = 10 * puissance;
        for (var i = 0; i < etapes.length; i++) {
            var candidat = etapes[i] * puissance;
            if (candidat >= brut && Number.isInteger(candidat)) { pas = candidat; break; }
        }
        return { pas: pas, maxi: Math.max(pas, Math.ceil(maximum / pas) * pas) };
    }

    function element(nom, attributs, parent) {
        var el = document.createElementNS(NS, nom);
        for (var cle in attributs) { el.setAttribute(cle, attributs[cle]); }
        if (parent) { parent.appendChild(el); }
        return el;
    }

    function dessiner() {
        var ancien = conteneur.querySelector('svg');
        if (ancien) { ancien.remove(); }

        var largeur = conteneur.clientWidth;
        var hauteur = 280;
        var marge = { haut: 14, droite: 14, bas: 32, gauche: 40 };
        var largeurTrace = largeur - marge.gauche - marge.droite;
        var hauteurTrace = hauteur - marge.haut - marge.bas;
        var basTrace = marge.haut + hauteurTrace;
        var axe = echelle(Math.max.apply(null, points.map(function (p) {
            return Math.max(valeur(p, series[0]), valeur(p, series[1]));
        })));
        var x = function (i) {
            return marge.gauche + (points.length === 1 ? largeurTrace / 2 : largeurTrace * i / (points.length - 1));
        };
        var y = function (v) { return basTrace - hauteurTrace * v / axe.maxi; };

        var svg = element('svg', { width: largeur, height: hauteur, 'aria-hidden': 'true', class: 'st-courbe-svg' });
        conteneur.insertBefore(svg, infobulle);

        // Grille horizontale légère + graduations de l'axe vertical
        for (var v = 0; v <= axe.maxi; v += axe.pas) {
            var yg = y(v);
            if (v > 0) {
                element('line', { x1: marge.gauche, x2: largeur - marge.droite, y1: yg, y2: yg, class: 'st-grille' }, svg);
            }
            element('line', { x1: marge.gauche - 5, x2: marge.gauche, y1: yg, y2: yg, class: 'st-axe' }, svg);
            var texte = element('text', { x: marge.gauche - 9, y: yg + 4, 'text-anchor': 'end', class: 'st-axe-texte' }, svg);
            texte.textContent = v;
        }

        // Axes gauche et bas
        element('line', { x1: marge.gauche, x2: marge.gauche, y1: marge.haut, y2: basTrace, class: 'st-axe' }, svg);
        element('line', { x1: marge.gauche, x2: largeur - marge.droite, y1: basTrace, y2: basTrace, class: 'st-axe' }, svg);

        // Graduations de dates : une par point si la place le permet, une date lisible tous les ~70px
        var ecart = points.length > 1 ? largeurTrace / (points.length - 1) : largeurTrace;
        var pasDates = Math.max(1, Math.ceil(70 / ecart));
        points.forEach(function (p, i) {
            var avecDate = i % pasDates === 0;
            if (!avecDate && ecart < 6) { return; }
            element('line', { x1: x(i), x2: x(i), y1: basTrace, y2: basTrace + (avecDate ? 5 : 3), class: 'st-axe' }, svg);
            if (avecDate) {
                var ancre = x(i) + 26 > largeur ? 'end' : 'middle';
                var date = element('text', { x: x(i), y: hauteur - 8, 'text-anchor': ancre, class: 'st-axe-texte' }, svg);
                date.textContent = dateCourte(p.date);
            }
        });

        // Repère vertical (survol)
        var repere = element('line', { y1: marge.haut, y2: basTrace, class: 'st-repere', visibility: 'hidden' }, svg);

        // Courbes épaisses, sans marqueurs (les points n'apparaissent qu'au survol)
        var marqueurs = series.map(function (s) {
            var chemin = points.map(function (p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(valeur(p, s)).toFixed(1); }).join(' ');
            // Liseré blanc sous la courbe : les croisements restent nets
            // fill/stroke posés aussi en attributs : la courbe reste correcte même sans la feuille de style
            element('path', { d: chemin, class: 'st-ligne-halo', fill: 'none', stroke: '#fff', 'stroke-width': 6 }, svg);
            element('path', { d: chemin, class: 'st-ligne-serie ' + s.classe, fill: 'none', stroke: s.couleur, 'stroke-width': 3 }, svg);
            return element('circle', { r: 5, class: 'st-point ' + s.classe, fill: s.couleur, stroke: '#fff', 'stroke-width': 2, visibility: 'hidden' }, svg);
        });

        geometrie = {
            x: x, y: y, repere: repere, marqueurs: marqueurs,
            largeurTrace: largeurTrace, gauche: marge.gauche,
            milieu: marge.haut + hauteurTrace / 2, bas: basTrace
        };
        if (indexActif !== null) { activer(indexActif); }
    }

    function activer(i) {
        indexActif = Math.max(0, Math.min(points.length - 1, i));
        var p = points[indexActif];
        var px = geometrie.x(indexActif);
        geometrie.repere.setAttribute('x1', px);
        geometrie.repere.setAttribute('x2', px);
        geometrie.repere.setAttribute('visibility', 'visible');
        series.forEach(function (s, n) {
            geometrie.marqueurs[n].setAttribute('cx', px);
            geometrie.marqueurs[n].setAttribute('cy', geometrie.y(valeur(p, s)));
            geometrie.marqueurs[n].setAttribute('visibility', 'visible');
        });

        infobulle.innerHTML = '';
        var titre = document.createElement('div');
        titre.className = 'st-infobulle-titre';
        titre.textContent = <?= json_encode(!empty($activite) && $parSemaine ? 'Semaine du ' : '') ?> + dateCourte(p.date);
        infobulle.appendChild(titre);
        series.forEach(function (s) {
            var ligne = document.createElement('div');
            ligne.className = 'st-infobulle-ligne';
            ligne.innerHTML = '<span class="st-pastille st-pastille-ligne ' + s.classe + '"></span>';
            var libelle = document.createElement('span');
            libelle.textContent = s.libelle;
            var chiffre = document.createElement('strong');
            chiffre.textContent = valeur(p, s);
            var detail = document.createElement('span');
            detail.className = 'st-infobulle-detail';
            detail.textContent = mode === 'cumul' ? '+' + p[s.jour] : 'cumul ' + p[s.cumul];
            ligne.appendChild(libelle);
            ligne.appendChild(chiffre);
            ligne.appendChild(detail);
            infobulle.appendChild(ligne);
        });
        infobulle.hidden = false;
        var largeurBulle = infobulle.offsetWidth;
        var gauche = px + 12;
        if (gauche + largeurBulle > conteneur.clientWidth) { gauche = px - largeurBulle - 12; }
        infobulle.style.left = Math.max(0, gauche) + 'px';

        // La bulle se place dans la moitié opposée aux points pour ne pas masquer les courbes
        var yPoints = series.map(function (s) { return geometrie.y(valeur(p, s)); });
        var pointsEnHaut = Math.min.apply(null, yPoints) < geometrie.milieu;
        infobulle.style.top = pointsEnHaut ? (geometrie.bas - infobulle.offsetHeight - 8) + 'px' : '8px';
    }

    function desactiver() {
        indexActif = null;
        infobulle.hidden = true;
        if (!geometrie) { return; }
        geometrie.repere.setAttribute('visibility', 'hidden');
        geometrie.marqueurs.forEach(function (m) { m.setAttribute('visibility', 'hidden'); });
    }

    // Toute la hauteur du graphique sert de zone de survol : point le plus proche en x
    conteneur.addEventListener('pointermove', function (e) {
        if (!geometrie) { return; }
        var rect = conteneur.getBoundingClientRect();
        var relatif = (e.clientX - rect.left - geometrie.gauche) / geometrie.largeurTrace;
        activer(Math.round(relatif * (points.length - 1)));
    });
    conteneur.addEventListener('pointerleave', desactiver);
    conteneur.addEventListener('blur', desactiver);
    conteneur.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            var depart = indexActif === null ? (e.key === 'ArrowRight' ? -1 : points.length) : indexActif;
            activer(depart + (e.key === 'ArrowRight' ? 1 : -1));
        } else if (e.key === 'Escape') {
            desactiver();
        }
    });

    // Bascule « Par jour / Cumulé »
    document.querySelectorAll('.st-bascule button').forEach(function (bouton) {
        bouton.addEventListener('click', function () {
            mode = bouton.getAttribute('data-mode');
            document.querySelectorAll('.st-bascule button').forEach(function (b) {
                b.setAttribute('aria-pressed', b === bouton ? 'true' : 'false');
            });
            if (sousTitre) { sousTitre.textContent = sousTitre.getAttribute('data-' + mode); }
            dessiner();
        });
    });

    dessiner();
    if ('ResizeObserver' in window) {
        var largeurPrecedente = conteneur.clientWidth;
        new ResizeObserver(function () {
            if (conteneur.clientWidth !== largeurPrecedente) {
                largeurPrecedente = conteneur.clientWidth;
                dessiner();
            }
        }).observe(conteneur);
    }
})();
</script>

<?php
// Assistant IA : analyse des statistiques (voir includes/assistant_widget.php)
$assistantPointAcces = 'assistant_stats.php';
$assistantTitre = 'Assistant statistiques';
$assistantSuggestions = [
    'Résume la participation globale en 5 points',
    'Quelle consultation mobilise le plus, et quel public ?',
    'Quels publics participent le moins ?',
    'Où en est la modération ?',
];
require '../../includes/assistant_widget.php';
?>

<?php require '../../includes/footer_dashboard.php'; ?>