<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/audit.php';
is_authenticated();

// Réservé au super administrateur
if ($_SESSION['role'] !== 'super_admin') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

// Première visite avant la migration : la table et ses protections sont créées ici
try {
    $db->query("SELECT 1 FROM journal_audit LIMIT 1");
} catch (PDOException $e) {
    audit_installer($db);
}

const LIGNES_PAR_PAGE = 50;
const LIGNES_MAX_EXPORT = 20000;

/* =========================================================
   FILTRES (tous validés : rien n'est recopié tel quel dans le SQL)
   ========================================================= */
$dateValide = static function (?string $valeur): ?string {
    $d = DateTime::createFromFormat('!Y-m-d', (string) $valeur);
    return $d && $d->format('Y-m-d') === $valeur ? $valeur : null;
};
$filtres = [
    'du'          => $dateValide($_GET['du'] ?? null),
    'au'          => $dateValide($_GET['au'] ?? null),
    'utilisateur' => mb_substr(trim((string) ($_GET['utilisateur'] ?? '')), 0, 50),
    'categorie'   => isset(AUDIT_CATEGORIES[$_GET['categorie'] ?? '']) ? $_GET['categorie'] : '',
    'resultat'    => in_array($_GET['resultat'] ?? '', ['succes', 'echec'], true) ? $_GET['resultat'] : '',
    'q'           => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100),
];

$conditions = [];
$parametres = [];
if ($filtres['du']) {
    $conditions[] = 'date_action >= :du';
    $parametres[':du'] = $filtres['du'] . ' 00:00:00';
}
if ($filtres['au']) {
    $conditions[] = 'date_action < :au + INTERVAL 1 DAY';
    $parametres[':au'] = $filtres['au'];
}
if ($filtres['utilisateur'] !== '') {
    $conditions[] = 'username = :utilisateur';
    $parametres[':utilisateur'] = $filtres['utilisateur'];
}
if ($filtres['categorie'] !== '') {
    $conditions[] = 'categorie = :categorie';
    $parametres[':categorie'] = $filtres['categorie'];
}
if ($filtres['resultat'] !== '') {
    $conditions[] = 'resultat = :resultat';
    $parametres[':resultat'] = $filtres['resultat'];
}
if ($filtres['q'] !== '') {
    // Recherche littérale : % et _ saisis ne servent pas de jokers
    $motif = '%' . addcslashes($filtres['q'], '%_\\') . '%';
    $conditions[] = '(cible_libelle LIKE :q1 OR details LIKE :q2 OR ip LIKE :q3 OR username LIKE :q4)';
    $parametres += [':q1' => $motif, ':q2' => $motif, ':q3' => $motif, ':q4' => $motif];
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$filtresActifs = array_filter($filtres, static fn($v) => $v !== null && $v !== '');

$libelleRole = static fn(?string $role): string => $role ? (AUDIT_ROLES[$role] ?? $role) : '—';
$libelleAction = static fn(string $action): string => AUDIT_ACTIONS[$action] ?? $action;

/* =========================================================
   EXPORT EXCEL (lignes filtrées) — avant toute sortie HTML
   ========================================================= */
if (($_GET['export'] ?? '') === 'xlsx') {
    require_once '../../includes/classeur_xlsx.php';

    $stmt = $db->prepare("SELECT * FROM journal_audit {$where} ORDER BY date_action DESC, id DESC LIMIT " . LIGNES_MAX_EXPORT);
    $stmt->execute($parametres);
    $entrees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // L'export est lui-même une action tracée (après lecture : il n'apparaît pas dans son propre fichier)
    $descriptionFiltres = [];
    foreach ($filtresActifs as $cle => $valeur) {
        $descriptionFiltres[] = $cle . ' = ' . ($cle === 'categorie' ? AUDIT_CATEGORIES[$valeur][0] : $valeur);
    }
    journaliser($db, 'export.journal', [
        'cible_libelle' => 'Journal d’audit',
        'details' => ['Lignes exportées' => count($entrees), 'Filtres' => $descriptionFiltres ?: ['aucun']],
    ]);

    $bleu = '3A3FB0';
    $gris = '6B7280';
    $stEntete = ['gras' => true, 'couleur' => 'FFFFFF', 'fond' => $bleu, 'bordure' => 'fine', 'couleur_bordure' => $bleu,
                 'align' => 'center', 'valign' => 'center', 'wrap' => true];
    $stSousTitre = ['italique' => true, 'taille' => 9, 'couleur' => $gris];
    $cellule = static fn(array $extra, bool $zebree): array
        => $extra + ['bordure' => 'fine', 'valign' => 'top'] + ($zebree ? ['fond' => 'F4F5FB'] : []);

    $classeur = new ClasseurXlsx('MRRI', 'Journal d’audit');
    $f = $classeur->feuille('Journal d’audit');
    $f->largeurs([20, 16, 20, 34, 30, 60, 10, 15])
      ->miseEnPage(true, '', '&L&8Ministère de la Réforme et des Relations avec les Institutions&C&8Journal d’audit — confidentiel&R&8Page &P / &N');
    $f->ligne(['Journal d’audit'], ['gras' => true, 'taille' => 16, 'couleur' => '1F2366'], 28);
    $f->ligne(['Ministère de la Réforme et des Relations avec les Institutions — Plateforme de consultation publique'], $stSousTitre, 14);
    $f->ligne(['Généré le ' . date('d/m/Y à H\hi') . ' par ' . ($_SESSION['username'] ?? 'super administrateur')
        . ' · Filtres : ' . ($descriptionFiltres ? implode(' ; ', $descriptionFiltres) : 'aucun')
        . (count($entrees) === LIGNES_MAX_EXPORT ? ' · Limité aux ' . LIGNES_MAX_EXPORT . ' lignes les plus récentes' : '')], $stSousTitre, 14);
    $f->ligne([], [], 8);
    foreach ([1, 2, 3] as $n) {
        $f->fusionner("A{$n}:H{$n}");
    }
    $ligneEntete = $f->ligne(['Date et heure', 'Utilisateur', 'Rôle', 'Action', 'Élément concerné', 'Détails', 'Résultat', 'Adresse IP'], $stEntete, 24);
    $f->figer('A' . ($ligneEntete + 1))->repeterLignesImpression($ligneEntete, $ligneEntete);

    if (!$entrees) {
        $f->ligne([['v' => 'Aucune entrée ne correspond aux filtres.', 's' => $stSousTitre]]);
    }
    foreach ($entrees as $i => $e) {
        $z = $i % 2 === 1;
        $echec = $e['resultat'] === 'echec';
        $f->ligne([
            ['v' => new DateTimeImmutable($e['date_action']), 's' => $cellule(['format' => 'dd/mm/yyyy hh:mm:ss', 'align' => 'center'], $z)],
            ['v' => $e['username'] ?? '—', 's' => $cellule(['gras' => true], $z)],
            ['v' => $libelleRole($e['role']), 's' => $cellule(['couleur' => $gris], $z)],
            ['v' => $libelleAction($e['action']), 's' => $cellule(['wrap' => true], $z)],
            ['v' => trim(($e['cible_libelle'] ?? '') . ($e['cible_id'] !== null ? ' (n° ' . $e['cible_id'] . ')' : '')), 's' => $cellule(['wrap' => true], $z)],
            ['v' => implode("\n", audit_details_lignes($e['details'])), 's' => $cellule(['wrap' => true, 'taille' => 9], $z)],
            ['v' => $echec ? 'Échec' : 'Succès', 's' => $cellule(['gras' => true, 'align' => 'center', 'couleur' => $echec ? 'B42318' : '1E7B45'], $z)],
            ['v' => $e['ip'] ?? '', 's' => $cellule(['couleur' => $gris], $z)],
        ]);
    }
    if ($entrees) {
        $f->filtrer("A{$ligneEntete}:H" . ($f->prochaineLigne() - 1));
    }

    $classeur->envoyer('journal_audit_' . date('Ymd_His') . '.xlsx');
    exit();
}

/* =========================================================
   EXPORT PDF (lignes filtrées) — avant toute sortie HTML
   Limité aux lignes les plus récentes : au-delà, un PDF devient
   trop lourd à produire et à lire (l'export Excel reste complet).
   ========================================================= */
if (($_GET['export'] ?? '') === 'pdf') {
    require_once '../../includes/export_pdf.php';
    $maxPdf = 2000;

    $stmt = $db->prepare("SELECT * FROM journal_audit {$where} ORDER BY date_action DESC, id DESC LIMIT " . $maxPdf);
    $stmt->execute($parametres);
    $entrees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $descriptionFiltres = [];
    foreach ($filtresActifs as $cle => $valeur) {
        $descriptionFiltres[] = $cle . ' = ' . ($cle === 'categorie' ? AUDIT_CATEGORIES[$valeur][0] : $valeur);
    }
    journaliser($db, 'export.journal', [
        'cible_libelle' => 'Journal d’audit',
        'details' => ['Format' => 'PDF', 'Lignes exportées' => count($entrees), 'Filtres' => $descriptionFiltres ?: ['aucun']],
    ]);

    $sousTitre = 'Par ' . pdf_h($_SESSION['username'] ?? 'super administrateur')
        . ' · Filtres : ' . pdf_h($descriptionFiltres ? implode(' ; ', $descriptionFiltres) : 'aucun')
        . ' · ' . count($entrees) . ' entrée' . (count($entrees) > 1 ? 's' : '')
        . (count($entrees) === $maxPdf ? ' (limité aux ' . $maxPdf . ' plus récentes ; l’export Excel est complet)' : '');

    $corps = '<table><thead><tr>'
        . '<th style="width:11%">Date et heure</th><th style="width:11%">Utilisateur</th><th style="width:16%">Action</th>'
        . '<th style="width:18%">Élément concerné</th><th>Détails</th><th style="width:7%">Résultat</th><th style="width:9%">Adresse IP</th>'
        . '</tr></thead><tbody>';
    if (!$entrees) {
        $corps .= '<tr><td colspan="7" class="muet c">Aucune entrée ne correspond aux filtres.</td></tr>';
    }
    foreach ($entrees as $e) {
        $echec = $e['resultat'] === 'echec';
        $horodatage = strtotime($e['date_action']);
        $details = audit_details_lignes($e['details']);
        $corps .= '<tr>'
            . '<td>' . date('d/m/Y', $horodatage) . '<br><span class="muet">' . date('H:i:s', $horodatage) . '</span></td>'
            . '<td><span class="gras">' . pdf_h($e['username'] ?? '—') . '</span><br><span class="muet petit">' . pdf_h($libelleRole($e['role'])) . '</span></td>'
            . '<td>' . pdf_h($libelleAction($e['action'])) . '</td>'
            . '<td>' . pdf_h($e['cible_libelle'] ?? '')
            . ($e['cible_id'] !== null ? '<br><span class="muet petit">' . pdf_h($e['cible_type']) . ' n° ' . pdf_h($e['cible_id']) . '</span>' : '') . '</td>'
            . '<td class="petit">' . ($details ? implode('<br>', array_map('pdf_h', $details)) : '<span class="muet">—</span>') . '</td>'
            . '<td class="c ' . ($echec ? 'rouge' : 'vert') . '">' . ($echec ? 'Échec' : 'Succès') . '</td>'
            . '<td class="muet petit">' . pdf_h($e['ip'] ?? '—') . '</td>'
            . '</tr>';
    }
    $corps .= '</tbody></table>';

    envoyer_pdf('Journal d’audit', $sousTitre, $corps, 'journal_audit_' . date('Ymd_His') . '.pdf', true, 'Document confidentiel');
    exit();
}

/* =========================================================
   INDICATEURS (indépendants des filtres)
   ========================================================= */
$indicateurs = $db->query(
    "SELECT
        SUM(date_action >= NOW() - INTERVAL 1 DAY) AS actions_24h,
        SUM(action IN ('connexion.echec', 'connexion.bloquee') AND date_action >= NOW() - INTERVAL 1 DAY) AS echecs_24h,
        COUNT(DISTINCT CASE WHEN date_action >= NOW() - INTERVAL 7 DAY AND id_utilisateur IS NOT NULL THEN username END) AS actifs_7j,
        COUNT(*) AS total,
        MIN(date_action) AS premiere
     FROM journal_audit"
)->fetch(PDO::FETCH_ASSOC);

/* =========================================================
   LISTE PAGINÉE
   ========================================================= */
$compter = $db->prepare("SELECT COUNT(*) FROM journal_audit {$where}");
$compter->execute($parametres);
$nbResultats = (int) $compter->fetchColumn();
$nbPages = max(1, (int) ceil($nbResultats / LIGNES_PAR_PAGE));
$page = min($nbPages, max(1, (int) ($_GET['page'] ?? 1)));

$liste = $db->prepare(
    "SELECT * FROM journal_audit {$where}
     ORDER BY date_action DESC, id DESC
     LIMIT " . LIGNES_PAR_PAGE . " OFFSET " . (($page - 1) * LIGNES_PAR_PAGE)
);
$liste->execute($parametres);
$entrees = $liste->fetchAll(PDO::FETCH_ASSOC);

// Utilisateurs présents dans le journal (liste déroulante du filtre)
$utilisateurs = $db->query(
    "SELECT username, MAX(role) AS role FROM journal_audit
     WHERE username IS NOT NULL AND id_utilisateur IS NOT NULL
     GROUP BY username ORDER BY username"
)->fetchAll(PDO::FETCH_ASSOC);

$h = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$lien = static fn(array $changements): string => 'journal_audit.php?' . http_build_query(array_merge($filtresActifs, $changements));

require '../../includes/header_dashboard.php';
?>

<div class="mrri-dashboard dashboard-super-admin">

    <?php $pageActive = 'journal'; require '../../includes/sidebar_super_admin.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Journal d’audit</strong>
            </div>
            <div class="mrri-user">
                <div class="mrri-user-avatar">SA</div>
                <div class="mrri-user-info">
                    <div class="mrri-user-name">Super administrateur</div>
                    <div class="mrri-user-role">Administration globale</div>
                </div>
            </div>
        </header>

        <section class="mrri-content">

            <?php afficher_flash(); ?>

            <div class="mrri-page-header">
                <div>
                    <div class="mrri-breadcrumb">Espace professionnel / <span class="active">Journal d’audit</span></div>
                    <h1 class="mrri-page-title">Journal d’audit</h1>
                    <p class="mrri-page-description">Qui a fait quoi, quand et depuis quelle adresse. Les entrées ne peuvent être ni modifiées ni supprimées.</p>
                </div>
                <div class="d-flex flex-wrap gap-2" data-zone="export">
                    <a href="<?= $h($lien(['export' => 'xlsx'])) ?>" class="mrri-btn mrri-btn-primary">
                        <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Exporter en Excel
                    </a>
                    <a href="<?= $h($lien(['export' => 'pdf'])) ?>" class="mrri-btn mrri-btn-outline">
                        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Exporter en PDF
                    </a>
                </div>
            </div>

            <div class="st-kpis">
                <div class="st-kpi">
                    <div class="lib">Actions (24 h)</div>
                    <div class="val"><?= (int) $indicateurs['actions_24h'] ?></div>
                </div>
                <div class="st-kpi">
                    <div class="lib">Connexions refusées (24 h)</div>
                    <div class="val<?= (int) $indicateurs['echecs_24h'] > 0 ? ' aud-alerte' : '' ?>"><?= (int) $indicateurs['echecs_24h'] ?></div>
                    <?php if ((int) $indicateurs['echecs_24h'] > 0): ?>
                        <a class="lib" href="journal_audit.php?categorie=connexion&amp;resultat=echec" data-zone-lien>Voir le détail</a>
                    <?php endif; ?>
                </div>
                <div class="st-kpi">
                    <div class="lib">Utilisateurs actifs (7 jours)</div>
                    <div class="val"><?= (int) $indicateurs['actifs_7j'] ?></div>
                </div>
                <div class="st-kpi">
                    <div class="lib">Entrées au total</div>
                    <div class="val"><?= (int) $indicateurs['total'] ?></div>
                    <?php if ($indicateurs['premiere']): ?>
                        <div class="lib">depuis le <?= date('d/m/Y', strtotime($indicateurs['premiere'])) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mrri-panel aud-panneau-filtres" data-zone="filtres">
                <div class="mrri-panel-header">
                    <h2 class="mrri-panel-title">Filtrer</h2>
                    <?php if ($filtresActifs): ?>
                        <a href="journal_audit.php" class="aud-reinit">Effacer les filtres</a>
                    <?php endif; ?>
                </div>
                <div class="mrri-panel-body">
                    <form method="get" action="journal_audit.php" class="aud-filtres">
                        <div>
                            <label class="mrri-form-label" for="du">Du</label>
                            <input type="date" id="du" name="du" class="mrri-form-control" value="<?= $h($filtres['du']) ?>">
                        </div>
                        <div>
                            <label class="mrri-form-label" for="au">Au</label>
                            <input type="date" id="au" name="au" class="mrri-form-control" value="<?= $h($filtres['au']) ?>">
                        </div>
                        <div>
                            <label class="mrri-form-label" for="utilisateur">Utilisateur</label>
                            <select id="utilisateur" name="utilisateur" class="mrri-form-control">
                                <option value="">Tous</option>
                                <?php foreach ($utilisateurs as $u): ?>
                                    <option value="<?= $h($u['username']) ?>" <?= $filtres['utilisateur'] === $u['username'] ? 'selected' : '' ?>>
                                        <?= $h($u['username']) ?> — <?= $h($libelleRole($u['role'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="mrri-form-label" for="categorie">Type d’action</label>
                            <select id="categorie" name="categorie" class="mrri-form-control">
                                <option value="">Toutes</option>
                                <?php foreach (AUDIT_CATEGORIES as $cle => [$libelle]): ?>
                                    <option value="<?= $cle ?>" <?= $filtres['categorie'] === $cle ? 'selected' : '' ?>><?= $h($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="mrri-form-label" for="resultat">Résultat</label>
                            <select id="resultat" name="resultat" class="mrri-form-control">
                                <option value="">Tous</option>
                                <option value="succes" <?= $filtres['resultat'] === 'succes' ? 'selected' : '' ?>>Succès</option>
                                <option value="echec" <?= $filtres['resultat'] === 'echec' ? 'selected' : '' ?>>Échec</option>
                            </select>
                        </div>
                        <div class="aud-filtre-large">
                            <label class="mrri-form-label" for="q">Rechercher</label>
                            <input type="search" id="q" name="q" class="mrri-form-control" maxlength="100"
                                   placeholder="Élément, détail, adresse IP…" value="<?= $h($filtres['q']) ?>">
                        </div>
                        <div class="aud-filtre-bouton">
                            <button type="submit" class="mrri-btn mrri-btn-primary">Appliquer</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="mrri-panel" data-zone="resultats">
                <div class="mrri-panel-header">
                    <h2 class="mrri-panel-title">
                        <?= $nbResultats ?> entrée<?= $nbResultats > 1 ? 's' : '' ?><?= $filtresActifs ? ' correspondant aux filtres' : '' ?>
                    </h2>
                    <?php if ($nbPages > 1): ?>
                        <span class="aud-pagination-info">Page <?= $page ?> / <?= $nbPages ?></span>
                    <?php endif; ?>
                </div>
                <div class="mrri-panel-body st-table-wrap">
                    <?php if (!$entrees): ?>
                        <p class="mrri-page-description">
                            <?= $filtresActifs ? 'Aucune entrée ne correspond à ces filtres.' : 'Le journal est vide pour le moment : les actions apparaîtront ici dès qu’elles auront lieu.' ?>
                        </p>
                    <?php else: ?>
                        <div class="mrri-vues-liste" data-vues="journal-audit" data-vue="tableau">
                        <table class="st-table aud-table">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Utilisateur</th>
                                    <th scope="col">Action</th>
                                    <th scope="col">Élément concerné</th>
                                    <th scope="col">Détails</th>
                                    <th scope="col">Adresse IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($entrees as $e): ?>
                                    <?php
                                        [$libelleCategorie, $couleur] = AUDIT_CATEGORIES[$e['categorie']] ?? [$e['categorie'], 'gris'];
                                        $echec = $e['resultat'] === 'echec';
                                        $details = audit_details_lignes($e['details']);
                                        $horodatage = strtotime($e['date_action']);
                                    ?>
                                    <tr class="<?= $echec ? 'aud-echec' : '' ?>">
                                        <td class="aud-date">
                                            <time datetime="<?= date('c', $horodatage) ?>">
                                                <?= date('d/m/Y', $horodatage) ?><br><span><?= date('H:i:s', $horodatage) ?></span>
                                            </time>
                                        </td>
                                        <td>
                                            <?php if ($e['username'] !== null): ?>
                                                <a href="<?= $h($lien(['utilisateur' => $e['username'], 'page' => null])) ?>" class="aud-utilisateur"
                                                   title="Voir toutes les actions de <?= $h($e['username']) ?>"><?= $h($e['username']) ?></a>
                                            <?php else: ?>
                                                <span class="aud-muet">—</span>
                                            <?php endif; ?>
                                            <div class="aud-muet"><?= $h($e['id_utilisateur'] === null && $e['categorie'] === 'connexion' ? 'non connecté' : $libelleRole($e['role'])) ?></div>
                                        </td>
                                        <td>
                                            <span class="st-badge aud-cat-<?= $couleur ?>"><?= $h($libelleCategorie) ?></span>
                                            <?php if ($echec): ?><span class="st-badge aud-badge-echec">Échec</span><?php endif; ?>
                                            <div class="aud-action"><?= $h($libelleAction($e['action'])) ?></div>
                                        </td>
                                        <td>
                                            <?= $h($e['cible_libelle'] ?? '') ?>
                                            <?php if ($e['cible_id'] !== null): ?>
                                                <div class="aud-muet"><?= $h($e['cible_type']) ?> n° <?= $h($e['cible_id']) ?></div>
                                            <?php elseif (($e['cible_libelle'] ?? '') === ''): ?>
                                                <span class="aud-muet">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="aud-details">
                                            <?php if ($details): ?>
                                                <ul>
                                                    <?php foreach ($details as $ligne): ?><li><?= $h($ligne) ?></li><?php endforeach; ?>
                                                </ul>
                                            <?php else: ?>
                                                <span class="aud-muet">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="aud-ip" title="<?= $h($e['navigateur'] ?? '') ?>"><?= $h($e['ip'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($nbPages > 1): ?>
                    <nav class="aud-pagination" aria-label="Pages du journal">
                        <?php if ($page > 1): ?>
                            <a href="<?= $h($lien(['page' => $page - 1])) ?>" class="mrri-btn mrri-btn-outline">← Plus récentes</a>
                        <?php endif; ?>
                        <span>Page <?= $page ?> sur <?= $nbPages ?></span>
                        <?php if ($page < $nbPages): ?>
                            <a href="<?= $h($lien(['page' => $page + 1])) ?>" class="mrri-btn mrri-btn-outline">Plus anciennes →</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>

        </section>
    </main>
</div>

<?php require '../../includes/footer_dashboard.php'; ?>
