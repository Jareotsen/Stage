<?php
/*
 * Fiche interne d'une structure, réservée au ministère (agent du ministère et
 * super administrateur) : informations, point focal, consultations avec leur
 * participation, tous les documents (publics et confidentiels), actualités.
 * La page qui l'inclut a déjà vérifié le rôle.
 *
 * Variables attendues :
 *   $sidebar, $pageActive          sidebar à inclure et lien actif
 *   $pageRetour, $libelleRetour    lien du fil d'Ariane
 *   $lienConsultation              callable(int $id): ?string, lien vers le dossier d'une consultation (null = pas de lien)
 *   $classeDashboard, $avatar, $nomUtilisateur, $roleUtilisateur  barre du haut
 */
/**
 * @var PDO    $db
 * @var string $sidebar
 * @var string $pageActive
 * @var string $pageRetour
 * @var string $libelleRetour
 * @var callable $lienConsultation
 * @var string $classeDashboard
 * @var string $avatar
 * @var string $nomUtilisateur
 * @var string $roleUtilisateur
 */
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/dates.php';
require_once __DIR__ . '/consultation_helpers.php';
require_once __DIR__ . '/documents.php';

$idStructure = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$structure = false;
if ($idStructure) {
    $stmt = $db->prepare(
        "SELECT s.*, c.nom_cat, p.nom_cat AS nom_cat_parente, u.username AS point_focal
         FROM structure s
         JOIN categories c ON c.id_cat = s.id_cat
         LEFT JOIN categories p ON p.id_cat = c.parent_id
         LEFT JOIN utilisateurs u ON u.id = s.id_responsable
         WHERE s.id_struc = :id"
    );
    $stmt->execute([':id' => $idStructure]);
    $structure = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$structure) {
    definir_flash("Structure introuvable.", 'erreur');
    header('Location: ' . $pageRetour);
    exit();
}

/* ---------- Consultations et participation ---------- */
$stmt = $db->prepare(
    "SELECT co.id_consultation, co.titre, co.theme, co.statut, co.date_ouverture, co.date_fermeture,
            (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation) AS nb_contributions,
            (SELECT COUNT(*) FROM contributions c WHERE c.id_consultation = co.id_consultation AND c.statut = 'en_attente') AS nb_en_attente,
            (SELECT COUNT(*) FROM votes v JOIN contributions c ON c.id_contribution = v.id_contribution
              WHERE c.id_consultation = co.id_consultation) AS nb_votes
     FROM consultations co
     WHERE co.id_structure = :id
     ORDER BY co.date_ouverture DESC"
);
$stmt->execute([':id' => $idStructure]);
$consultations = $stmt->fetchAll(PDO::FETCH_ASSOC);

$nbOuvertes = 0;
$totalContributions = 0;
$totalVotes = 0;
foreach ($consultations as $c) {
    $nbOuvertes += consultationEstOuverte($c) ? 1 : 0;
    $totalContributions += (int) $c['nb_contributions'];
    $totalVotes += (int) $c['nb_votes'];
}

/* ---------- Documents (publics et confidentiels) ---------- */
$stmt = $db->prepare(
    "SELECT d.*, co.titre AS titre_consultation
     FROM documents d
     LEFT JOIN consultations co ON co.id_consultation = d.id_consultation
     WHERE d.id_structure = :id
     ORDER BY d.date_ajout DESC"
);
$stmt->execute([':id' => $idStructure]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
$nbConfidentiels = count(array_filter($documents, static fn($d) => (int) $d['est_public'] !== 1));

/* ---------- Actualités ---------- */
$stmt = $db->prepare(
    "SELECT id_actu, titre, contenu, date_publication
     FROM actualites WHERE id_structure = :id
     ORDER BY date_publication DESC, id_actu DESC"
);
$stmt->execute([':id' => $idStructure]);
$actualites = $stmt->fetchAll(PDO::FETCH_ASSOC);

$extrait = static function (?string $texte, int $longueur = 180): string {
    $texte = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $texte)));
    return mb_strlen($texte) > $longueur ? rtrim(mb_substr($texte, 0, $longueur)) . '…' : $texte;
};

$categorie = $structure['nom_cat_parente']
    ? $structure['nom_cat_parente'] . ' › ' . $structure['nom_cat']
    : $structure['nom_cat'];

// Informations affichées seulement si elles sont renseignées
$informations = array_filter([
    'Sigle'              => $structure['sigle'],
    'Catégorie'          => $categorie,
    'Dirigeant'          => trim(($structure['directeur_general'] ?? '') . ($structure['fonction_dirigeant'] ? ' — ' . $structure['fonction_dirigeant'] : '')),
    'En poste depuis'    => $structure['dirigeant_depuis'] ? formaterDateFr($structure['dirigeant_depuis']) : null,
    'Date de création'   => $structure['date_creation'] ? formaterDateFr($structure['date_creation']) : null,
    'Texte fondateur'    => $structure['texte_fondateur'],
    'Adresse'            => $structure['adresse'],
    'Téléphone'          => $structure['telephone'],
    'Email'              => $structure['email'],
    'Site web'           => $structure['site_web'],
], static fn($v) => $v !== null && trim((string) $v) !== '');

$sectionsTexte = array_filter([
    'Mission'     => $structure['mission'],
    'Historique'  => $structure['historique'],
    'Composition' => $structure['composition'],
], static fn($v) => $v !== null && trim((string) $v) !== '');

require __DIR__ . '/header_dashboard.php';
?>

<style>
    .sf-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 6px; }
    .sf-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: .72rem; font-weight: 700; white-space: nowrap; }
    .sf-badge.vert { background: #E5F5EC; color: #0B6B3A; }
    .sf-badge.gris { background: #EEF1F2; color: #667085; }
    .sf-badge.or { background: #FFF4DB; color: #8A5A00; }
    .sf-badge.rouge { background: #FDECEC; color: #B42318; }
    .sf-badge.bleu { background: #E8EDFB; color: #1B3FAE; }

    .sf-infos { display: grid; grid-template-columns: minmax(120px, max-content) 1fr; gap: 10px 18px; margin: 0; font-size: .88rem; }
    .sf-infos dt { color: #667085; font-weight: 600; }
    .sf-infos dd { margin: 0; color: #1D2939; overflow-wrap: anywhere; }
    .sf-texte h3 { margin: 18px 0 6px; font-size: .9rem; font-weight: 700; color: #1D2939; }
    .sf-texte h3:first-child { margin-top: 0; }
    .sf-texte p { margin: 0; color: #344054; font-size: .88rem; line-height: 1.6; white-space: pre-line; }

    .sf-liste { list-style: none; margin: 0; padding: 0; }
    .sf-liste li { padding: 12px 0; border-bottom: 1px solid #F1EDE3; }
    .sf-liste li:first-child { padding-top: 0; }
    .sf-liste li:last-child { border-bottom: 0; padding-bottom: 0; }
    .sf-ligne { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .sf-titre { flex: 1 1 200px; min-width: 0; color: #1D2939; font-weight: 600; font-size: .9rem; overflow-wrap: anywhere; }
    a.sf-titre { color: #1B3FAE; text-decoration: none; }
    a.sf-titre:hover { text-decoration: underline; }
    .sf-sous { margin-top: 4px; color: #667085; font-size: .78rem; }
    .sf-chiffres { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 6px; font-size: .78rem; color: #344054; }
    .sf-chiffres b { color: #1D2939; }
    .sf-extrait { margin: 4px 0 0; color: #475467; font-size: .84rem; line-height: 1.5; }
    .sf-pf { display: flex; align-items: center; gap: 10px; font-size: .9rem; }
    .sf-pf i { font-size: 1.3rem; color: #0B6B3A; }
    .sf-pf.absent i { color: #B42318; }
</style>

<div class="mrri-dashboard <?= echapper($classeDashboard) ?>">

    <?php require __DIR__ . '/' . $sidebar; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Fiche de structure</strong>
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
                    <div class="mrri-breadcrumb"><a href="<?= echapper($pageRetour) ?>"><?= echapper($libelleRetour) ?></a> / <span class="active">Fiche interne</span></div>
                    <h1 class="mrri-page-title"><?= echapper($structure['nom_struc']) ?></h1>
                    <div class="sf-meta">
                        <?php if ($structure['sigle']): ?><span class="sf-badge bleu"><?= echapper($structure['sigle']) ?></span><?php endif; ?>
                        <span class="sf-badge gris"><?= echapper($categorie) ?></span>
                        <span class="sf-badge or"><i class="bi bi-lock" aria-hidden="true"></i> Fiche interne au ministère</span>
                    </div>
                </div>
            </div>

            <div class="mrri-stat-grid">
                <div class="mrri-stat-card stat-nuit">
                    <div class="mrri-stat-icon"><i class="bi bi-megaphone" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Consultations (<?= $nbOuvertes ?> ouverte<?= $nbOuvertes > 1 ? 's' : '' ?>)</div>
                    <div class="mrri-stat-value"><?= count($consultations) ?></div>
                </div>
                <div class="mrri-stat-card stat-vert">
                    <div class="mrri-stat-icon"><i class="bi bi-chat-square-text" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Contributions · votes</div>
                    <div class="mrri-stat-value"><?= $totalContributions ?> · <?= $totalVotes ?></div>
                </div>
                <div class="mrri-stat-card stat-or">
                    <div class="mrri-stat-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Documents (<?= $nbConfidentiels ?> confidentiel<?= $nbConfidentiels > 1 ? 's' : '' ?>)</div>
                    <div class="mrri-stat-value"><?= count($documents) ?></div>
                </div>
                <div class="mrri-stat-card stat-bleu">
                    <div class="mrri-stat-icon"><i class="bi bi-newspaper" aria-hidden="true"></i></div>
                    <div class="mrri-stat-label">Actualités</div>
                    <div class="mrri-stat-value"><?= count($actualites) ?></div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-xl-8 d-flex flex-column gap-4">

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Consultations (<?= count($consultations) ?>)</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (!$consultations): ?>
                                <div class="cx-vide"><strong>Aucune consultation</strong><p>Cette structure n'a encore lancé aucune consultation.</p></div>
                            <?php else: ?>
                                <ul class="sf-liste">
                                    <?php foreach ($consultations as $c): ?>
                                        <?php $ouverte = consultationEstOuverte($c); $lien = $lienConsultation((int) $c['id_consultation']); ?>
                                        <li>
                                            <div class="sf-ligne">
                                                <?php if ($lien): ?>
                                                    <a class="sf-titre" href="<?= echapper($lien) ?>"><?= echapper($c['titre']) ?></a>
                                                <?php else: ?>
                                                    <span class="sf-titre"><?= echapper($c['titre']) ?></span>
                                                <?php endif; ?>
                                                <span class="sf-badge or"><?= libelleTheme($c['theme']) ?></span>
                                                <span class="sf-badge <?= $ouverte ? 'vert' : 'gris' ?>"><?= $ouverte ? 'Ouverte' : 'Fermée' ?></span>
                                            </div>
                                            <div class="sf-sous">
                                                Ouverte le <?= formaterDateFr($c['date_ouverture']) ?>
                                                <?= $c['date_fermeture'] ? ' · clôture le ' . formaterDateFr($c['date_fermeture']) : ' · sans date de clôture' ?>
                                            </div>
                                            <div class="sf-chiffres">
                                                <span><b><?= (int) $c['nb_contributions'] ?></b> contribution<?= $c['nb_contributions'] > 1 ? 's' : '' ?></span>
                                                <span><b><?= (int) $c['nb_votes'] ?></b> vote<?= $c['nb_votes'] > 1 ? 's' : '' ?></span>
                                                <?php if ($c['nb_en_attente'] > 0): ?>
                                                    <span class="sf-badge rouge"><?= (int) $c['nb_en_attente'] ?> en attente de modération</span>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Actualités (<?= count($actualites) ?>)</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (!$actualites): ?>
                                <div class="cx-vide"><strong>Aucune actualité</strong><p>Cette structure n'a publié aucune actualité.</p></div>
                            <?php else: ?>
                                <ul class="sf-liste">
                                    <?php foreach ($actualites as $a): ?>
                                        <li>
                                            <div class="sf-ligne">
                                                <span class="sf-titre"><?= echapper($a['titre']) ?></span>
                                                <span class="sf-sous" style="margin:0;"><?= $a['date_publication'] ? formaterDateFr($a['date_publication']) : '' ?></span>
                                            </div>
                                            <?php if (trim((string) $a['contenu']) !== ''): ?>
                                                <p class="sf-extrait"><?= echapper($extrait($a['contenu'])) ?></p>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($sectionsTexte): ?>
                        <div class="mrri-panel">
                            <div class="mrri-panel-header">
                                <h2 class="mrri-panel-title">Présentation</h2>
                            </div>
                            <div class="mrri-panel-body sf-texte">
                                <?php foreach ($sectionsTexte as $titre => $texte): ?>
                                    <h3><?= echapper($titre) ?></h3>
                                    <p><?= echapper($texte) ?></p>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-xl-4 d-flex flex-column gap-4">

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Point focal</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if ($structure['point_focal']): ?>
                                <div class="sf-pf"><i class="bi bi-person-check" aria-hidden="true"></i><strong><?= echapper($structure['point_focal']) ?></strong></div>
                            <?php else: ?>
                                <div class="sf-pf absent"><i class="bi bi-person-dash" aria-hidden="true"></i>Aucun point focal rattaché</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Informations</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <dl class="sf-infos">
                                <?php foreach ($informations as $libelle => $valeur): ?>
                                    <dt><?= echapper($libelle) ?></dt>
                                    <dd>
                                        <?php if ($libelle === 'Email' && filter_var($valeur, FILTER_VALIDATE_EMAIL)): ?>
                                            <a href="mailto:<?= echapper($valeur) ?>"><?= echapper($valeur) ?></a>
                                        <?php elseif ($libelle === 'Site web' && preg_match('~^https?://~i', $valeur)): ?>
                                            <a href="<?= echapper($valeur) ?>" target="_blank" rel="noopener"><?= echapper($valeur) ?></a>
                                        <?php else: ?>
                                            <?= echapper($valeur) ?>
                                        <?php endif; ?>
                                    </dd>
                                <?php endforeach; ?>
                            </dl>
                        </div>
                    </div>

                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Documents (<?= count($documents) ?>)</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <?php if (!$documents): ?>
                                <div class="cx-vide"><strong>Aucun document</strong><p>Aucun document n'a été déposé par cette structure.</p></div>
                            <?php else: ?>
                                <ul class="sf-liste">
                                    <?php foreach ($documents as $d): ?>
                                        <?php
                                            $public = (int) $d['est_public'] === 1;
                                            $nom = trim((string) $d['nom_affichage']) ?: 'Document sans titre';
                                            $accessible = document_accessible($db, $d);
                                        ?>
                                        <li>
                                            <div class="sf-ligne">
                                                <?php if ($accessible): ?>
                                                    <a class="sf-titre" href="../telecharger.php?id_document=<?= (int) $d['id_document'] ?>"><?= echapper($nom) ?></a>
                                                <?php else: ?>
                                                    <span class="sf-titre" title="Consultation réservée aux agents du ministère et au point focal de la structure"><?= echapper($nom) ?></span>
                                                <?php endif; ?>
                                                <span class="sf-badge <?= $public ? 'vert' : 'rouge' ?>"><?= $public ? 'Public' : 'Confidentiel' ?></span>
                                            </div>
                                            <div class="sf-sous">
                                                <?= $d['date_ajout'] ? 'Ajouté le ' . formaterDateFr($d['date_ajout']) : '' ?>
                                                <?= $d['titre_consultation'] ? ' · ' . echapper($d['titre_consultation']) : '' ?>
                                            </div>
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
