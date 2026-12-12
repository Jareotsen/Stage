<?php
/*
 * Dossier d'une consultation côté espace professionnel : présentation, chiffres
 * de participation, avis des citoyens, documents, fermeture anticipée.
 * Partagé par le point focal et l'agent du ministère. La page qui l'inclut a déjà
 * vérifié le rôle ET que l'utilisateur a le droit de voir cette consultation.
 *
 * Variables attendues :
 *   $consultation         ligne de la consultation (+ nom_struc si consultation de structure)
 *   $idStructureFermeture null = aucune restriction (agent) ; sinon id de la structure du point focal
 *   $avecModeration       true : l'utilisateur modère (agent) → avis de tous les statuts + lien « Modérer »
 *   $documentsVisibles    'tous' (agent) ou 'structure' (publics + ceux de la structure du point focal)
 *   $pageRetour           lien vers la liste des consultations
 *   $sidebar, $pageActive sidebar à inclure et lien actif
 *   $classeDashboard, $avatar, $nomUtilisateur, $roleUtilisateur  affichage de la barre du haut
 */

/**
 * @var PDO      $db
 * @var array    $consultation
 * @var int|null $idStructureFermeture
 * @var bool     $avecModeration
 * @var string   $documentsVisibles
 * @var string   $pageRetour
 * @var string   $sidebar
 * @var string   $classeDashboard
 * @var string   $avatar
 * @var string   $nomUtilisateur
 * @var string   $roleUtilisateur
 */

require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/dates.php';
require_once __DIR__ . '/consultation_helpers.php';
require_once __DIR__ . '/consult_utils.php';
require_once __DIR__ . '/consultations_gestion.php';
require_once __DIR__ . '/documents.php';

$idConsultation = (int) $consultation['id_consultation'];
$urlPage = 'consultation.php?id=' . $idConsultation;

/* ---------- Fermeture anticipée ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Requête invalide. Veuillez réessayer.');
    }
    if (($_POST['action'] ?? '') === 'fermer') {
        $ok = fermer_consultation($db, $idConsultation, $idStructureFermeture);
        definir_flash(
            $ok ? "Consultation fermée." : "Action impossible : consultation déjà fermée.",
            $ok ? 'succes' : 'erreur'
        );
    }
    header("Location: $urlPage");
    exit();
}

/* ---------- Chiffres de participation ---------- */
$parStatut = ['validee' => 0, 'en_attente' => 0, 'rejetee' => 0];
$stmt = $db->prepare("SELECT statut, COUNT(*) FROM contributions WHERE id_consultation = :id GROUP BY statut");
$stmt->execute([':id' => $idConsultation]);
foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $statut => $nb) {
    if (isset($parStatut[$statut])) {
        $parStatut[$statut] = (int) $nb;
    }
}
$nbContributions = array_sum($parStatut);

$stmt = $db->prepare(
    "SELECT COALESCE(SUM(v.valeur_vote = 'pour'), 0) AS pour, COALESCE(SUM(v.valeur_vote = 'contre'), 0) AS contre
     FROM votes v JOIN contributions c ON c.id_contribution = v.id_contribution
     WHERE c.id_consultation = :id"
);
$stmt->execute([':id' => $idConsultation]);
$votes = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['pour' => 0, 'contre' => 0];
$nbVotes = (int) $votes['pour'] + (int) $votes['contre'];
$partPour = $nbVotes > 0 ? (int) round(100 * (int) $votes['pour'] / $nbVotes) : 0;

/* ---------- Avis des citoyens ---------- */
// Sans droit de modération : uniquement les avis publiés
$libellesStatuts = ['validee' => 'Publiées', 'en_attente' => 'En attente', 'rejetee' => 'Rejetées'];
$statutAffiche = 'validee';
if ($avecModeration && isset($libellesStatuts[$_GET['statut'] ?? ''])) {
    $statutAffiche = $_GET['statut'];
}
$tri = ($_GET['tri'] ?? '') === 'votes' && $statutAffiche === 'validee' ? 'votes' : 'recent';

$contribStmt = $db->prepare(
    "SELECT c.id_contribution, c.email_contributeur, c.contenu, c.date_contribution, c.statut,
            COALESCE(SUM(v.valeur_vote = 'pour'), 0) AS nb_pour, COALESCE(SUM(v.valeur_vote = 'contre'), 0) AS nb_contre
     FROM contributions c
     LEFT JOIN votes v ON v.id_contribution = c.id_contribution
     WHERE c.id_consultation = :id AND c.statut = :statut
     GROUP BY c.id_contribution
     ORDER BY " . ($tri === 'votes' ? 'COUNT(v.id_contribution) DESC, ' : '') . "c.date_contribution DESC"
);
$contribStmt->execute([':id' => $idConsultation, ':statut' => $statutAffiche]);
$contributions = $contribStmt->fetchAll(PDO::FETCH_ASSOC);

$lienAvis = static function (array $params) use ($urlPage, $statutAffiche, $tri): string {
    $params += ['statut' => $statutAffiche, 'tri' => $tri];
    $requete = array_filter([
        'statut' => $params['statut'] !== 'validee' ? $params['statut'] : null,
        'tri' => $params['tri'] !== 'recent' ? $params['tri'] : null,
    ]);
    return $urlPage . ($requete ? '&' . http_build_query($requete) : '') . '#contributions';
};

/* ---------- Documents ---------- */
// Point focal : documents publics et ceux de sa structure (jamais les notes du conseil)
$sqlDocuments = "SELECT d.id_document, d.nom_affichage, d.doc_url, d.est_public, d.date_ajout, u.username AS auteur
                 FROM documents d
                 LEFT JOIN utilisateurs u ON u.id = d.id_auteur
                 WHERE d.id_consultation = :id";
$paramsDocuments = [':id' => $idConsultation];
if ($documentsVisibles !== 'tous') {
    $sqlDocuments .= " AND (d.est_public = 1 OR d.id_structure = :id_structure)";
    $paramsDocuments[':id_structure'] = (int) $idStructureFermeture;
}
$docsStmt = $db->prepare($sqlDocuments . " ORDER BY d.date_ajout DESC");
$docsStmt->execute($paramsDocuments);
$documents = $docsStmt->fetchAll(PDO::FETCH_ASSOC);

$ouverte = consultationEstOuverte($consultation);
$joursRestants = null;
if ($ouverte && !empty($consultation['date_fermeture'])) {
    $joursRestants = (int) floor((strtotime($consultation['date_fermeture'] . ' 23:59:59') - time()) / 86400);
}
$token = generer_token_csrf();

require __DIR__ . '/header_dashboard.php';
?>

<style>
    .pc-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: .72rem; font-weight: 700; white-space: nowrap; }
    .pc-badge.ouverte, .pc-badge.public, .pc-badge.validee { background: #E5F5EC; color: #0B6B3A; }
    .pc-badge.fermee { background: #EEF1F2; color: #667085; }
    .pc-badge.theme, .pc-badge.en_attente { background: #FFF4DB; color: #8A5A00; }
    .pc-badge.prive, .pc-badge.rejetee { background: #FDECEC; color: #B42318; }
    .pc-badge.generale { background: #E8EDFB; color: #1B3FAE; }
    .pc-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 6px; }
    .pc-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .pc-btn-fermer { padding: 10px 18px; border: 1px solid #c0392b; border-radius: 10px; background: #fff; color: #c0392b; font-weight: 700; font-size: .85rem; cursor: pointer; }
    .pc-btn-fermer:hover { background: #c0392b; color: #fff; }
    .pc-texte { white-space: pre-line; font-size: .92rem; line-height: 1.7; color: #344054; }
    .pc-votes-barre { display: flex; height: 10px; margin: 14px 0 8px; overflow: hidden; border-radius: 999px; background: #EEF1F2; }
    .pc-votes-barre .pour { background: #12A150; }
    .pc-votes-barre .contre { background: #D92D20; }
    .pc-votes-legende { display: flex; justify-content: space-between; font-size: .8rem; font-weight: 700; }
    .pc-votes-legende .pour { color: #0B6B3A; }
    .pc-votes-legende .contre { color: #B42318; }
    .pc-sous-titre { margin: 0 0 4px; color: #172033; font-size: .88rem; font-weight: 700; }
    .pc-sous-titre-suite { margin-top: 22px; padding-top: 18px; border-top: 1px solid #E9E4D7; }
    .pc-explication { margin: 0; color: #667085; font-size: .78rem; line-height: 1.5; }
    .pc-repartition { list-style: none; margin: 10px 0 0; padding: 0; }
    .pc-repartition small { display: block; color: #8A93A6; font-size: .72rem; }
    .pc-repartition li { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-top: 1px solid #F1EDE3; font-size: .85rem; }
    .pc-repartition b { font-weight: 700; }
    .pc-repartition a { color: inherit; text-decoration: none; }
    .pc-repartition a:hover b { color: #006B30; }
    .pc-tri { display: flex; flex-wrap: wrap; gap: 6px; }
    .pc-tri a { padding: 5px 12px; border: 1px solid #E4E7EC; border-radius: 999px; font-size: .76rem; font-weight: 600; color: #344054; text-decoration: none; }
    .pc-tri a.actif { border-color: #006B30; background: #006B30; color: #fff; }
    .pc-onglets { margin-bottom: 14px; }
    .pc-onglets a .nb { margin-left: 4px; opacity: .75; }
    .pc-contrib { padding: 16px 18px; border: 1px solid #EEEAE0; border-radius: 12px; background: #fff; }
    .pc-contrib-tete { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 8px; color: #667085; font-size: .78rem; }
    .pc-contrib p { margin: 0; color: #1D2939; font-size: .9rem; line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
    .pc-contrib-votes { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-top: 10px; font-size: .78rem; font-weight: 700; }
    .pc-contrib-votes .pour { color: #0B6B3A; }
    .pc-contrib-votes .contre { color: #B42318; }
    .pc-contrib-votes .moderer { margin-left: auto; color: #8A5A00; }
    .pc-docs { list-style: none; margin: 0; padding: 0; }
    .pc-docs li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 10px 0; border-bottom: 1px solid #F1EDE3; font-size: .85rem; }
    .pc-docs li:last-child { border-bottom: 0; }
    .pc-docs a { color: #1B3FAE; font-weight: 600; }
    .pc-docs .titre { flex: 1 1 160px; min-width: 0; overflow-wrap: anywhere; }
    .pc-docs small { flex-basis: 100%; color: #667085; }
</style>

<div class="mrri-dashboard <?= echapper($classeDashboard) ?>">

    <?php $pageActive = 'consultations'; require __DIR__ . '/' . $sidebar; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Dossier de consultation</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar"><?= echapper($avatar) ?></div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name"><?= echapper($nomUtilisateur) ?></div>
                    <div class="mrri-user-role"><?= echapper($roleUtilisateur) ?></div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb"><a href="<?= echapper($pageRetour) ?>">Consultations</a> / <span class="active">Dossier</span></div>
                    <h1 class="mrri-page-title"><?= echapper($consultation['titre']) ?></h1>
                    <div class="pc-meta">
                        <?php if ($avecModeration): ?>
                            <?php if (empty($consultation['id_structure'])): ?>
                                <span class="pc-badge generale">Consultation générale</span>
                            <?php else: ?>
                                <span class="pc-badge public"><?= echapper($consultation['nom_struc'] ?? 'Structure') ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <span class="pc-badge theme"><?= libelleTheme($consultation['theme']) ?></span>
                        <span class="pc-badge <?= $ouverte ? 'ouverte' : 'fermee' ?>"><?= $ouverte ? 'Ouverte' : 'Fermée' ?></span>
                        <span class="mrri-page-description" style="margin:0;">
                            Ouverte le <?= formaterDateFr($consultation['date_ouverture']) ?>
                            <?php if (!empty($consultation['date_fermeture'])): ?>
                                · clôture le <?= formaterDateFr($consultation['date_fermeture']) ?>
                                <?php if ($joursRestants !== null): ?>
                                    (<?= $joursRestants <= 0 ? 'dernier jour' : $joursRestants . ' jour' . ($joursRestants > 1 ? 's' : '') . ' restant' . ($joursRestants > 1 ? 's' : '') ?>)
                                <?php endif; ?>
                            <?php else: ?>
                                · sans date de clôture
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
                <div class="pc-actions">
                    <a href="../public/consultation_detail.php?id=<?= $idConsultation ?>" class="mrri-btn mrri-btn-outline" target="_blank" rel="noopener">
                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Page publique
                    </a>
                    <?php if ($ouverte): ?>
                        <form action="" method="post"
                              data-confirmer-titre="Fermer la consultation ?" data-confirmer="Plus aucune contribution ni aucun vote ne sera possible." data-confirmer-bouton="Fermer" data-confirmer-type="danger">
                            <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
                            <input type="hidden" name="action" value="fermer">
                            <button type="submit" class="pc-btn-fermer">Fermer la consultation</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mrri-stat-grid">
                <a href="<?= echapper($lienAvis(['statut' => 'validee'])) ?>" class="mrri-stat-card stat-nuit">
                    <div class="mrri-stat-icon"><i class="bi bi-chat-square-text" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Contributions reçues</div>
                    <div class="mrri-stat-value"><?= $nbContributions ?></div>
                </a>
                <a href="<?= echapper($lienAvis(['statut' => 'validee'])) ?>" class="mrri-stat-card stat-vert">
                    <div class="mrri-stat-icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Publiées</div>
                    <div class="mrri-stat-value"><?= $parStatut['validee'] ?></div>
                </a>
                <?php if ($avecModeration): ?>
                    <a href="<?= echapper($lienAvis(['statut' => 'en_attente', 'tri' => 'recent'])) ?>" class="mrri-stat-card <?= $parStatut['en_attente'] > 0 ? 'stat-danger' : 'stat-or' ?>">
                <?php else: ?>
                    <div class="mrri-stat-card stat-or">
                <?php endif; ?>
                    <div class="mrri-stat-icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">En attente de modération</div>
                    <div class="mrri-stat-value"><?= $parStatut['en_attente'] ?></div>
                <?= $avecModeration ? '</a>' : '</div>' ?>
                <div class="mrri-stat-card stat-bleu">
                    <div class="mrri-stat-icon"><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Votes des citoyens</div>
                    <div class="mrri-stat-value"><?= $nbVotes ?></div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-xl-8 d-flex flex-column gap-4">

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Présentation</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="pc-texte"><?= echapper($consultation['contenu']) ?></div>
                        </div>
                    </div>

                    <div class="mrri-panel" id="contributions">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Avis des citoyens (<?= count($contributions) ?>)</h2>
                            <?php if ($statutAffiche === 'validee' && count($contributions) > 1): ?>
                                <nav class="pc-tri" aria-label="Trier les avis">
                                    <a href="<?= echapper($lienAvis(['tri' => 'recent'])) ?>" class="<?= $tri === 'recent' ? 'actif' : '' ?>">Plus récents</a>
                                    <a href="<?= echapper($lienAvis(['tri' => 'votes'])) ?>" class="<?= $tri === 'votes' ? 'actif' : '' ?>">Plus votés</a>
                                </nav>
                            <?php endif; ?>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if ($avecModeration): ?>
                                <nav class="pc-tri pc-onglets" aria-label="Filtrer les avis par statut">
                                    <?php foreach ($libellesStatuts as $cle => $libelle): ?>
                                        <a href="<?= echapper($lienAvis(['statut' => $cle, 'tri' => 'recent'])) ?>" class="<?= $statutAffiche === $cle ? 'actif' : '' ?>"
                                           <?= $statutAffiche === $cle ? 'aria-current="page"' : '' ?>>
                                            <?= $libelle ?><span class="nb"><?= $parStatut[$cle] ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </nav>
                            <?php else: ?>
                                <p class="mrri-page-description" style="margin-top:0;">
                                    Contributions validées par la modération du ministère.
                                    <?php if ($parStatut['en_attente'] + $parStatut['rejetee'] > 0): ?>
                                        <?= $parStatut['en_attente'] ?> en attente et <?= $parStatut['rejetee'] ?> rejetée<?= $parStatut['rejetee'] > 1 ? 's' : '' ?> ne sont pas affichées.
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>

                            <?php if (empty($contributions)): ?>
                                <div class="cx-vide">
                                    <?php if ($statutAffiche === 'en_attente'): ?>
                                        <strong>Aucun avis en attente</strong>
                                        <p>Tous les avis de cette consultation ont été modérés.</p>
                                    <?php elseif ($statutAffiche === 'rejetee'): ?>
                                        <strong>Aucun avis rejeté</strong>
                                        <p>Aucune contribution n'a été refusée pour cette consultation.</p>
                                    <?php else: ?>
                                        <strong>Aucun avis publié pour le moment</strong>
                                        <p>Les contributions apparaîtront ici dès qu'elles auront été validées.</p>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="pc-contribs" data-vues="contributions-dossier" data-vue="tableau" style="--vue-min: 300px; --vue-gap: 14px; --vue-gap-tableau: 12px;">
                                    <?php foreach ($contributions as $contrib): ?>
                                        <article class="pc-contrib">
                                            <div class="pc-contrib-tete">
                                                <?php if ($avecModeration): ?>
                                                    <span class="pc-badge <?= echapper($contrib['statut']) ?>"><?= echapper(rtrim($libellesStatuts[$contrib['statut']] ?? '', 's')) ?></span>
                                                <?php endif; ?>
                                                <span><i class="bi bi-person" aria-hidden="true"></i> <?= echapper(masquerEmail((string) $contrib['email_contributeur'])) ?></span>
                                                <span>· <?= formaterDateFr($contrib['date_contribution']) ?></span>
                                            </div>
                                            <p><?= echapper($contrib['contenu']) ?></p>
                                            <div class="pc-contrib-votes">
                                                <?php if ($contrib['statut'] === 'validee'): ?>
                                                    <span class="pour"><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i> <?= (int) $contrib['nb_pour'] ?> pour</span>
                                                    <span class="contre"><i class="bi bi-hand-thumbs-down" aria-hidden="true"></i> <?= (int) $contrib['nb_contre'] ?> contre</span>
                                                <?php elseif ($contrib['statut'] === 'en_attente'): ?>
                                                    <a href="moderation.php?statut=en_attente" class="moderer"><i class="bi bi-shield-check" aria-hidden="true"></i> Modérer</a>
                                                <?php endif; ?>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 d-flex flex-column gap-4">

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Participation</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <h3 class="pc-sous-titre">Votes sur les avis</h3>
                            <p class="pc-explication">Sous chaque avis publié, les citoyens peuvent voter « pour » ou « contre ». Total de <?= $nbVotes ?> vote<?= $nbVotes > 1 ? 's' : '' ?>, tous avis confondus.</p>
                            <?php if ($nbVotes > 0): ?>
                                <div class="pc-votes-barre" role="img" aria-label="<?= $partPour ?> % de votes pour, <?= 100 - $partPour ?> % contre">
                                    <span class="pour" style="width: <?= $partPour ?>%"></span>
                                    <span class="contre" style="width: <?= 100 - $partPour ?>%"></span>
                                </div>
                                <div class="pc-votes-legende">
                                    <span class="pour"><?= (int) $votes['pour'] ?> pour (<?= $partPour ?> %)</span>
                                    <span class="contre"><?= (int) $votes['contre'] ?> contre (<?= 100 - $partPour ?> %)</span>
                                </div>
                            <?php else: ?>
                                <p class="cx-note" style="margin-top:0;">Aucun vote pour le moment.</p>
                            <?php endif; ?>
                            <h3 class="pc-sous-titre pc-sous-titre-suite">Contributions par statut</h3>
                            <p class="pc-explication">Avis écrits déposés par les citoyens (<?= $nbContributions ?> au total), selon la décision de la modération du ministère.</p>
                            <ul class="pc-repartition">
                                <?php
                                $lignesStatut = [
                                    'validee' => ['Publiées', 'Validées, visibles par tous'],
                                    'en_attente' => ['En attente de modération', 'Pas encore traitées, non visibles'],
                                    'rejetee' => ['Rejetées', 'Refusées, jamais publiées'],
                                ];
                                ?>
                                <?php foreach ($lignesStatut as $cle => [$libelle, $aide]): ?>
                                    <li>
                                        <?php if ($avecModeration): ?>
                                            <a href="<?= echapper($lienAvis(['statut' => $cle, 'tri' => 'recent'])) ?>" class="d-flex justify-content-between align-items-center w-100">
                                                <span><?= $libelle ?><small><?= $aide ?></small></span><b><?= $parStatut[$cle] ?></b>
                                            </a>
                                        <?php else: ?>
                                            <span><?= $libelle ?><small><?= $aide ?></small></span><b><?= $parStatut[$cle] ?></b>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Documents (<?= count($documents) ?>)</h2>
                            <a href="documents_consultation.php?id=<?= $idConsultation ?>" class="cx-lien-fleche">Gérer</a>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (empty($documents)): ?>
                                <p class="cx-note" style="margin-top:0;">Aucun document joint.</p>
                                <a href="documents_consultation.php?id=<?= $idConsultation ?>#modal-ajouter-document" class="mrri-btn mrri-btn-outline">Ajouter un document</a>
                            <?php else: ?>
                                <ul class="pc-docs">
                                    <?php foreach ($documents as $d): ?>
                                        <li>
                                            <span class="pc-badge <?= $d['est_public'] ? 'public' : 'prive' ?>"><?= $d['est_public'] ? 'Public' : 'Confidentiel' ?></span>
                                            <a class="titre" href="../public/document.php?id=<?= (int) $d['id_document'] ?>"><?= echapper($d['nom_affichage']) ?></a>
                                            <a href="../telecharger.php?id_document=<?= (int) $d['id_document'] ?>" aria-label="Télécharger <?= echapper($d['nom_affichage']) ?>"><i class="bi bi-download" aria-hidden="true"></i></a>
                                            <small>
                                                <?= strtoupper(echapper(document_extension($d))) ?>
                                                <?= !empty($d['date_ajout']) ? ' · ' . formaterDateFr($d['date_ajout']) : '' ?>
                                                <?= !empty($d['auteur']) ? ' · par ' . echapper($d['auteur']) : '' ?>
                                            </small>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        </section>
    </main>
</div>

<?php require __DIR__ . '/footer_dashboard.php'; ?>
