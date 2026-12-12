<?php
/* =========================================================
   RÉSUMÉ ANONYME DES STATISTIQUES (pour l'assistant IA)
   construire_resume_statistiques($db) renvoie un tableau de CHIFFRES
   uniquement : aucun e-mail, aucun contenu de contribution.
   C'est ce résumé — et rien d'autre — qui est envoyé au service d'IA.
   L'IA n'a donc jamais accès à la base de données.
   ========================================================= */

require_once __DIR__ . '/consultation_helpers.php';

const STATS_LIBELLES = [
    'genre' => ['femme' => 'Femme', 'homme' => 'Homme'],
    'tranche_age' => [
        'moins_18' => 'Moins de 18 ans', '18_24' => '18-24 ans', '25_34' => '25-34 ans',
        '35_44' => '35-44 ans', '45_54' => '45-54 ans', '55_plus' => '55 ans et plus',
    ],
    'secteur_activite' => [
        'secteur_public' => 'Secteur public', 'secteur_prive' => 'Secteur privé',
        'independant' => 'Indépendant', 'etudiant' => 'Étudiant(e)',
        'sans_emploi' => 'Sans emploi', 'autre' => 'Autre',
    ],
];

function construire_resume_statistiques(PDO $db): array
{
    /* ---------- 1. Chiffres par consultation (mêmes sous-requêtes que statistiques.php) ---------- */
    $consultations = $db->query(
        "SELECT co.id_consultation, co.titre, co.theme, co.statut, co.date_ouverture, co.date_fermeture,
                s.nom_struc,
                (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation) AS contributions,
                (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation AND c.statut = 'validee') AS validees,
                (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation AND c.statut = 'en_attente') AS en_attente,
                (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation AND c.statut = 'rejetee') AS rejetees,
                (SELECT COUNT(*) FROM votes v JOIN contributions c ON c.id_contribution = v.id_contribution
                  WHERE c.id_consultation = co.id_consultation AND v.valeur_vote = 'pour') AS votes_pour,
                (SELECT COUNT(*) FROM votes v JOIN contributions c ON c.id_contribution = v.id_contribution
                  WHERE c.id_consultation = co.id_consultation AND v.valeur_vote = 'contre') AS votes_contre
         FROM consultations co
         LEFT JOIN structure s ON s.id_struc = co.id_structure
         ORDER BY co.date_ouverture DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    /* ---------- 2. Participants distincts (contributeurs OU votants) par consultation ---------- */
    // Sous-requête réutilisée : une ligne par (consultation, personne)
    $participants = "SELECT c.id_consultation, c.email_contributeur AS email FROM contributions c
                     UNION
                     SELECT c.id_consultation, v.email_votant AS email
                       FROM votes v JOIN contributions c ON c.id_contribution = v.id_contribution";

    $nbParticipants = [];
    foreach ($db->query("SELECT id_consultation, COUNT(DISTINCT email) AS nb FROM ($participants) p GROUP BY id_consultation") as $l) {
        $nbParticipants[(int) $l['id_consultation']] = (int) $l['nb'];
    }

    // Profil (genre, âge, secteur) des participants de chaque consultation
    $profils = [];
    foreach (STATS_LIBELLES as $colonne => $libelles) {
        $stmt = $db->query(
            "SELECT p.id_consultation, ci.{$colonne} AS categorie, COUNT(DISTINCT p.email) AS nb
             FROM ($participants) p
             JOIN citoyens ci ON ci.email = p.email
             GROUP BY p.id_consultation, ci.{$colonne}"
        );
        foreach ($stmt as $l) {
            $libelle = $libelles[$l['categorie']] ?? $l['categorie'];
            $profils[(int) $l['id_consultation']][$colonne][$libelle] = (int) $l['nb'];
        }
    }

    /* ---------- 3. Mise en forme par consultation ---------- */
    $listeConsultations = [];
    $totaux = ['contributions' => 0, 'validees' => 0, 'en_attente' => 0, 'rejetees' => 0, 'votes_pour' => 0, 'votes_contre' => 0];
    $nbOuvertes = 0;
    foreach ($consultations as $c) {
        $id = (int) $c['id_consultation'];
        $ouverte = consultationEstOuverte($c);
        $nbOuvertes += $ouverte ? 1 : 0;
        foreach ($totaux as $cle => $_) {
            $totaux[$cle] += (int) $c[$cle];
        }
        $moderees = (int) $c['validees'] + (int) $c['rejetees'];
        $listeConsultations[] = [
            'titre'            => $c['titre'],
            'theme'            => $c['theme'] ?: 'non précisé',
            'structure'        => $c['nom_struc'] ?: 'Ministère',
            'etat'             => $ouverte ? 'ouverte' : 'fermée',
            'ouverture'        => $c['date_ouverture'] ? substr($c['date_ouverture'], 0, 10) : null,
            'fermeture'        => $c['date_fermeture'] ? substr($c['date_fermeture'], 0, 10) : null,
            'participants'     => $nbParticipants[$id] ?? 0,
            'contributions'    => (int) $c['contributions'],
            'validees'         => (int) $c['validees'],
            'en_attente'       => (int) $c['en_attente'],
            'rejetees'         => (int) $c['rejetees'],
            'taux_validation_pct' => $moderees ? round(100 * (int) $c['validees'] / $moderees, 1) : null,
            'votes_pour'       => (int) $c['votes_pour'],
            'votes_contre'     => (int) $c['votes_contre'],
            'profil_participants' => [
                'genre'   => $profils[$id]['genre'] ?? [],
                'age'     => $profils[$id]['tranche_age'] ?? [],
                'secteur' => $profils[$id]['secteur_activite'] ?? [],
            ],
        ];
    }

    /* ---------- 4. Profil de l'ensemble des citoyens inscrits ---------- */
    $profilGlobal = [];
    foreach (STATS_LIBELLES as $colonne => $libelles) {
        foreach ($db->query("SELECT {$colonne} AS categorie, COUNT(*) AS nb FROM citoyens GROUP BY {$colonne}") as $l) {
            $profilGlobal[$colonne][$libelles[$l['categorie']] ?? $l['categorie']] = (int) $l['nb'];
        }
    }

    /* ---------- 5. Activité par semaine (contributions et votes) ---------- */
    $activite = [];
    $requetesActivite = [
        'contributions' => "SELECT DATE_FORMAT(date_contribution, '%x-S%v') AS semaine, COUNT(*) AS nb
                            FROM contributions WHERE date_contribution IS NOT NULL GROUP BY semaine",
        'votes'         => "SELECT DATE_FORMAT(date_vote, '%x-S%v') AS semaine, COUNT(*) AS nb
                            FROM votes WHERE date_vote IS NOT NULL GROUP BY semaine",
    ];
    foreach ($requetesActivite as $type => $sql) {
        foreach ($db->query($sql) as $l) {
            $activite[$l['semaine']][$type] = (int) $l['nb'];
        }
    }
    ksort($activite);

    $participantsUniques = (int) $db->query(
        "SELECT COUNT(*) FROM (SELECT email_contributeur AS email FROM contributions
                               UNION SELECT email_votant FROM votes) t"
    )->fetchColumn();

    return [
        'date_du_jour' => date('Y-m-d'),
        'totaux' => [
            'consultations'        => count($consultations),
            'consultations_ouvertes' => $nbOuvertes,
            'participants_uniques' => $participantsUniques,
            'citoyens_inscrits'    => array_sum($profilGlobal['genre'] ?? []),
        ] + $totaux,
        'profil_citoyens_inscrits' => [
            'genre'   => $profilGlobal['genre'] ?? [],
            'age'     => $profilGlobal['tranche_age'] ?? [],
            'secteur' => $profilGlobal['secteur_activite'] ?? [],
        ],
        'activite_par_semaine' => $activite,
        'consultations' => $listeConsultations,
    ];
}
