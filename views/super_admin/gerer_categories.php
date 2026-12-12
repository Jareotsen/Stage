<?php
require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/audit.php';
is_authenticated();

if ($_SESSION['role'] !== 'super_admin') {
    redirection_vers_les_dashboards($_SESSION['role']);
}

$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
    exit('Requête invalide.');
}
    $action = $_POST['action'] ?? '';

    if ($action === 'ajouter') {
        $nomCat = trim($_POST['nom_cat'] ?? '');
        // Catégorie parente facultative : doit être une catégorie racine existante
        $parentId = filter_var($_POST['parent_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $parentValide = true;
        if ($parentId !== null) {
            $verifParent = $db->prepare("SELECT COUNT(*) FROM categories WHERE id_cat = :id AND parent_id IS NULL");
            $verifParent->execute([':id' => $parentId]);
            $parentValide = (int) $verifParent->fetchColumn() === 1;
        }

        if ($nomCat === '') {
            $erreur = "Le nom de la catégorie ne peut pas être vide.";
        } elseif (mb_strlen($nomCat) > 150) {
            $erreur = "Le nom de la catégorie ne doit pas dépasser 150 caractères.";
        } elseif (!$parentValide) {
            $erreur = "La catégorie parente choisie est invalide.";
        } else {
            try {
                $ajouter = $db->prepare("INSERT INTO categories (nom_cat, parent_id) VALUES (:nom_cat, :parent_id)");
                $ajouter->execute([':nom_cat' => $nomCat, ':parent_id' => $parentId]);
                $idNouvelleCategorie = $db->lastInsertId();
                $nomParent = null;
                if ($parentId !== null) {
                    $parentStmt = $db->prepare("SELECT nom_cat FROM categories WHERE id_cat = :id");
                    $parentStmt->execute([':id' => $parentId]);
                    $nomParent = $parentStmt->fetchColumn() ?: null;
                }
                journaliser($db, 'categorie.creation', [
                    'cible_type' => 'categorie', 'cible_id' => $idNouvelleCategorie, 'cible_libelle' => $nomCat,
                    'details' => $nomParent ? ['Catégorie parente' => $nomParent] : null,
                ]);
                definir_flash("Catégorie ajoutée avec succès.");
                header("Location: gerer_categories.php");
                exit();
            } catch (PDOException $e) {
                $erreur = $e->getCode() === '23000' ? "Cette catégorie existe déjà." : "Une erreur est survenue lors de l'ajout.";
            }
        }
    } elseif ($action === 'renommer') {
        $idCat = (int) ($_POST['id_cat'] ?? 0);
        $nouveauNom = trim($_POST['nom_cat'] ?? '');

        $verifCategorie = $db->prepare("SELECT nom_cat FROM categories WHERE id_cat = :id_cat");
        $verifCategorie->execute([':id_cat' => $idCat]);
        $ancienNom = $verifCategorie->fetchColumn();

        if ($ancienNom === false) {
            $erreur = "Cette catégorie n'existe pas.";
        } elseif ($nouveauNom === '') {
            $erreur = "Le nom de la catégorie ne peut pas être vide.";
        } elseif (mb_strlen($nouveauNom) > 150) {
            $erreur = "Le nom de la catégorie ne doit pas dépasser 150 caractères.";
        } elseif ($nouveauNom === $ancienNom) {
            definir_flash("Le nom de la catégorie est inchangé.", 'warning');
            header("Location: gerer_categories.php");
            exit();
        } else {
            try {
                $renommer = $db->prepare("UPDATE categories SET nom_cat = :nom_cat WHERE id_cat = :id_cat");
                $renommer->execute([':nom_cat' => $nouveauNom, ':id_cat' => $idCat]);
                journaliser($db, 'categorie.renommage', [
                    'cible_type' => 'categorie', 'cible_id' => $idCat, 'cible_libelle' => $nouveauNom,
                    'details' => ['Nom' => ['avant' => $ancienNom, 'apres' => $nouveauNom]],
                ]);
                definir_flash("Catégorie « " . $ancienNom . " » renommée en « " . $nouveauNom . " ».");
                header("Location: gerer_categories.php");
                exit();
            } catch (PDOException $e) {
                // nom_cat est unique en base : deux catégories ne peuvent pas porter le même nom
                if ($e->getCode() === '23000') {
                    $erreur = "Une autre catégorie porte déjà ce nom.";
                } else {
                    error_log("Renommage catégorie : " . $e->getMessage());
                    $erreur = "Une erreur est survenue lors du renommage.";
                }
            }
        }
    } elseif ($action === 'supprimer') {
        $idCat = (int) ($_POST['id_cat'] ?? 0);
        $compter = $db->prepare("SELECT COUNT(*) AS nb FROM structure WHERE id_cat = :id_cat");
        $compter->execute([':id_cat' => $idCat]);
        $nbStructures = $compter->fetch(PDO::FETCH_ASSOC)['nb'];

        // Une catégorie parente ne peut pas disparaître tant qu'elle a des sous-catégories
        $compterEnfants = $db->prepare("SELECT COUNT(*) FROM categories WHERE parent_id = :id_cat");
        $compterEnfants->execute([':id_cat' => $idCat]);
        $nbSousCategories = (int) $compterEnfants->fetchColumn();

        if ($nbStructures > 0) {
            $erreur = "Impossible de supprimer : " . $nbStructures . " structure(s) utilisent encore cette catégorie.";
        } elseif ($nbSousCategories > 0) {
            $erreur = "Impossible de supprimer : cette catégorie contient " . $nbSousCategories . " sous-catégorie(s). Supprimez-les d'abord.";
        } else {
            try {
                $nomStmt = $db->prepare("SELECT nom_cat FROM categories WHERE id_cat = :id_cat");
                $nomStmt->execute([':id_cat' => $idCat]);
                $nomSupprime = $nomStmt->fetchColumn();
                $supprimer = $db->prepare("DELETE FROM categories WHERE id_cat = :id_cat");
                $supprimer->execute([':id_cat' => $idCat]);
                if ($supprimer->rowCount() === 1) {
                    journaliser($db, 'categorie.suppression', [
                        'cible_type' => 'categorie', 'cible_id' => $idCat, 'cible_libelle' => $nomSupprime ?: null,
                    ]);
                }
                definir_flash("Catégorie supprimée.");
                header("Location: gerer_categories.php");
                exit();
            } catch (PDOException $e) {
                error_log("Suppression catégorie : " . $e->getMessage());
                $erreur = "Impossible de supprimer cette catégorie : elle est encore utilisée.";
            }
        }
    }
}

$categoriesStmt = $db->query("
    SELECT categories.id_cat, categories.nom_cat, categories.parent_id, parent.nom_cat AS nom_parent,
           (SELECT COUNT(*) FROM structure WHERE structure.id_cat = categories.id_cat) AS nb_structures,
           (SELECT COUNT(*) FROM categories enfant WHERE enfant.parent_id = categories.id_cat) AS nb_sous_categories
    FROM categories
    LEFT JOIN categories parent ON parent.id_cat = categories.parent_id
    ORDER BY COALESCE(parent.nom_cat, categories.nom_cat), categories.parent_id IS NOT NULL, categories.nom_cat
");
$categories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);
$categoriesRacines = array_filter($categories, static fn($c) => $c['parent_id'] === null);

// Structures de chaque catégorie, avec leur point focal éventuel
$structuresStmt = $db->query("
    SELECT s.id_struc, s.nom_struc, s.sigle, s.id_cat, u.username AS point_focal
    FROM structure s
    LEFT JOIN utilisateurs u ON u.id = s.id_responsable
    ORDER BY s.nom_struc
");
$structuresParCategorie = [];
$nbStructuresTotal = 0;
$nbAvecPointFocal = 0;
foreach ($structuresStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
    $structuresParCategorie[(int) $s['id_cat']][] = $s;
    $nbStructuresTotal++;
    $nbAvecPointFocal += $s['point_focal'] !== null ? 1 : 0;
}

// Arborescence : catégorie principale → ses sous-catégories
$sousCategories = [];
foreach ($categories as $c) {
    if ($c['parent_id'] !== null) {
        $sousCategories[(int) $c['parent_id']][] = $c;
    }
}
$nbSousCategoriesTotal = count($categories) - count($categoriesRacines);

$jeton = generer_token_csrf();
$erreurHorsAjout = $erreur && ($_POST['action'] ?? '') !== 'ajouter';

require '../../includes/header_dashboard.php';

/**
 * Bloc d'une catégorie (principale ou sous-catégorie) : en-tête, actions, structures.
 */
$afficherCategorie = static function (array $cat, array $structures, bool $estSous, string $jeton): void {
    $id = (int) $cat['id_cat'];
    $nbStruc = (int) $cat['nb_structures'];
    $nbSous = (int) $cat['nb_sous_categories'];
    $supprimable = $nbStruc === 0 && $nbSous === 0;
    $recherche = mb_strtolower($cat['nom_cat']);
    ?>
    <div class="sc-cat<?= $estSous ? ' sc-cat-sous' : '' ?>" data-sc-cat data-sc-nom="<?= htmlspecialchars($recherche) ?>">
        <div class="sc-cat-tete">
            <span class="sc-cat-icone" aria-hidden="true">
                <i class="bi <?= $estSous ? 'bi-diagram-2' : 'bi-layers' ?>"></i>
            </span>
            <div class="sc-cat-titre">
                <<?= $estSous ? 'h3' : 'h2' ?>><?= htmlspecialchars($cat['nom_cat']) ?></<?= $estSous ? 'h3' : 'h2' ?>>
                <span class="sc-cat-meta">
                    <?= $nbStruc ?> structure<?= $nbStruc > 1 ? 's' : '' ?><?= $nbSous > 0 ? ' · ' . $nbSous . ' sous-catégorie' . ($nbSous > 1 ? 's' : '') : '' ?>
                </span>
            </div>
            <div class="sc-cat-actions">
                <button type="button" class="sc-icone-btn" data-bs-toggle="collapse" data-bs-target="#renommer-<?= $id ?>"
                        aria-expanded="false" aria-controls="renommer-<?= $id ?>" title="Renommer">
                    <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Renommer « <?= htmlspecialchars($cat['nom_cat']) ?> »</span>
                </button>
                <form action="" method="post" data-confirmer-titre="Supprimer la catégorie ?" data-confirmer="Cette action est définitive." data-confirmer-bouton="Supprimer" data-confirmer-type="danger">
                    <input type="hidden" name="action" value="supprimer">
                    <input type="hidden" name="id_cat" value="<?= $id ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($jeton) ?>">
                    <button type="submit" class="sc-icone-btn danger" <?= $supprimable ? '' : 'disabled' ?>
                            title="<?= $supprimable ? 'Supprimer' : 'Impossible : la catégorie contient encore des structures ou des sous-catégories' ?>">
                        <i class="bi bi-trash3" aria-hidden="true"></i><span class="visually-hidden">Supprimer « <?= htmlspecialchars($cat['nom_cat']) ?> »</span>
                    </button>
                </form>
            </div>
        </div>

        <form action="" method="post" id="renommer-<?= $id ?>" class="collapse sc-renommer">
            <input type="hidden" name="action" value="renommer">
            <input type="hidden" name="id_cat" value="<?= $id ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($jeton) ?>">
            <input type="text" name="nom_cat" class="form-control form-control-sm" maxlength="150" required
                   value="<?= htmlspecialchars($cat['nom_cat']) ?>"
                   aria-label="Nouveau nom pour la catégorie <?= htmlspecialchars($cat['nom_cat']) ?>">
            <button type="submit" class="btn btn-mrri btn-sm">Enregistrer</button>
        </form>

        <?php if ($structures): ?>
            <ul class="sc-structures">
                <?php foreach ($structures as $s): ?>
                    <?php $aPf = $s['point_focal'] !== null; ?>
                    <li data-sc-structure data-sc-texte="<?= htmlspecialchars(mb_strtolower($s['nom_struc'] . ' ' . ($s['sigle'] ?? '') . ' ' . ($s['point_focal'] ?? ''))) ?>">
                        <span class="sc-sigle"><?= htmlspecialchars($s['sigle'] ?: mb_strtoupper(mb_substr($s['nom_struc'], 0, 3))) ?></span>
                        <span class="sc-nom"><?= htmlspecialchars($s['nom_struc']) ?></span>
                        <span class="sc-pf <?= $aPf ? 'oui' : 'non' ?>">
                            <i class="bi <?= $aPf ? 'bi-person-check' : 'bi-person-dash' ?>" aria-hidden="true"></i>
                            <?= $aPf ? htmlspecialchars($s['point_focal']) : 'Aucun point focal' ?>
                        </span>
                        <a class="sc-fiche" href="../public/fiche.php?id=<?= (int) $s['id_struc'] ?>" target="_blank" rel="noopener"
                           aria-label="Voir la fiche publique de <?= htmlspecialchars($s['nom_struc']) ?> (nouvel onglet)">
                            Fiche <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php elseif (!$estSous || $nbSous === 0): ?>
            <p class="sc-vide">Aucune structure dans cette catégorie.</p>
        <?php endif; ?>
    </div>
    <?php
};
?>

<style>
    .sc-chiffres { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; margin-bottom: 22px; }
    .sc-chiffre { padding: 16px 18px; border-radius: 14px; background: #fff; box-shadow: var(--cx-ombre); }
    .sc-chiffre span { display: block; color: var(--cx-gris); font-size: .78rem; }
    .sc-chiffre b { display: block; margin-top: 2px; color: var(--cx-texte); font-size: 1.45rem; letter-spacing: -.02em; }
    .sc-chiffre small { color: var(--cx-gris); font-size: .74rem; }

    .sc-barre { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 18px; }
    .sc-recherche { position: relative; flex: 1 1 280px; max-width: 460px; }
    .sc-recherche i { position: absolute; top: 50%; left: 14px; transform: translateY(-50%); color: var(--cx-gris); }
    .sc-recherche input { width: 100%; min-height: 44px; padding: 10px 14px 10px 40px; border: 1px solid var(--cx-champ); border-radius: 12px; background: #fff; font-size: .9rem; }
    .sc-recherche input:focus { outline: 0; border-color: var(--cx-vert); box-shadow: 0 0 0 4px rgba(0, 154, 68, .14); }
    .sc-resultat { color: var(--cx-gris); font-size: .82rem; }

    .sc-liste { display: grid; gap: 18px; }
    .sc-carte { padding: 6px 22px 10px; border-radius: 16px; background: #fff; box-shadow: var(--cx-ombre); }

    .sc-cat { padding: 14px 0; }
    .sc-cat-sous { margin-left: 22px; padding-left: 18px; border-left: 2px solid var(--cx-ligne-douce); }
    .sc-cat + .sc-cat-sous, .sc-cat-sous + .sc-cat-sous { border-top: 0; }
    .sc-cat-tete { display: flex; align-items: center; gap: 14px; }
    .sc-cat-icone { display: flex; flex: 0 0 40px; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 12px; background: var(--cx-vert-pale); color: var(--cx-vert-fonce); font-size: 1.05rem; }
    .sc-cat-sous .sc-cat-icone { flex-basis: 32px; width: 32px; height: 32px; border-radius: 10px; background: var(--cx-bleu-pale); color: var(--cx-bleu-roi); font-size: .9rem; }
    .sc-cat-titre { flex: 1 1 auto; min-width: 0; }
    .sc-cat-titre h2, .sc-cat-titre h3 { margin: 0; color: var(--cx-texte); font-size: 1.02rem; font-weight: 700; overflow-wrap: anywhere; }
    .sc-cat-titre h3 { font-size: .92rem; }
    .sc-cat-meta { color: var(--cx-gris); font-size: .76rem; }
    .sc-cat-actions { display: flex; flex-shrink: 0; gap: 6px; }
    .sc-cat-actions form { margin: 0; }
    .sc-icone-btn { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border: 1px solid var(--cx-ligne); border-radius: 10px; background: #fff; color: var(--cx-gris); cursor: pointer; transition: background .15s ease, color .15s ease, border-color .15s ease; }
    .sc-icone-btn:hover { border-color: var(--cx-vert); background: var(--cx-vert-brume); color: var(--cx-vert-fonce); }
    .sc-icone-btn.danger:hover { border-color: #F1C9C4; background: #FEF3F2; color: #B42318; }
    .sc-icone-btn:disabled { opacity: .4; cursor: not-allowed; }
    .sc-icone-btn:disabled:hover { border-color: var(--cx-ligne); background: #fff; color: var(--cx-gris); }
    .sc-renommer { gap: 8px; margin: 12px 0 0 54px; max-width: 520px; }
    .sc-renommer.show, .sc-renommer.collapsing { display: flex; }

    .sc-structures { list-style: none; margin: 12px 0 0 54px; padding: 0; border: 1px solid var(--cx-ligne-douce); border-radius: 12px; overflow: hidden; }
    .sc-cat-sous .sc-structures { margin-left: 46px; }
    .sc-structures li { display: grid; grid-template-columns: 74px minmax(0, 1fr) auto auto; align-items: center; gap: 14px; padding: 11px 14px; border-top: 1px solid var(--cx-ligne-douce); transition: background .15s ease; }
    .sc-structures li:first-child { border-top: 0; }
    .sc-structures li:hover { background: var(--cx-tuile); }
    .sc-sigle { justify-self: start; max-width: 100%; padding: 3px 8px; overflow: hidden; border-radius: 6px; background: var(--cx-vert-pale); color: var(--cx-vert-fonce); font-size: .7rem; font-weight: 800; letter-spacing: .04em; text-overflow: ellipsis; white-space: nowrap; }
    .sc-nom { color: var(--cx-texte); font-size: .88rem; font-weight: 500; line-height: 1.4; }
    .sc-pf { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: .74rem; font-weight: 600; white-space: nowrap; }
    .sc-pf.oui { background: #E5F5EC; color: #0B6B3A; }
    .sc-pf.non { background: #F2F4F7; color: #667085; }
    .sc-fiche { color: var(--cx-bleu-roi); font-size: .8rem; font-weight: 600; text-decoration: none; white-space: nowrap; }
    .sc-fiche:hover { text-decoration: underline; text-underline-offset: 3px; }
    .sc-vide { margin: 10px 0 0 54px; color: var(--cx-gris); font-size: .82rem; font-style: italic; }
    /* La recherche masque des éléments : [hidden] doit l'emporter sur display: grid/flex */
    [data-sc-carte][hidden], [data-sc-cat][hidden], [data-sc-structure][hidden], .sc-aucun[hidden] { display: none !important; }
    .sc-vues { margin-left: auto; }

    /* Affichage : les catégories restent l'une sous l'autre, seules les structures changent */
    .sc-liste { --vue-min: 100%; --vue-gap: 18px; --vue-gap-tableau: 18px; }

    /* Grille : une carte par structure */
    .sc-liste[data-vue="grille"] .sc-structures { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr)); gap: 12px; border: 0; border-radius: 0; overflow: visible; }
    .sc-liste[data-vue="grille"] .sc-structures li { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; padding: 14px 16px; border: 1px solid var(--cx-ligne-douce); border-radius: 12px; background: #fff; transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease; }
    .sc-liste[data-vue="grille"] .sc-structures li:first-child { border-top: 1px solid var(--cx-ligne-douce); }
    .sc-liste[data-vue="grille"] .sc-structures li:hover { border-color: #C9D8CE; background: #fff; box-shadow: 0 12px 26px rgba(16, 24, 40, .08); transform: translateY(-2px); }
    .sc-liste[data-vue="grille"] .sc-nom { flex: 1 1 auto; font-weight: 600; }
    .sc-liste[data-vue="grille"] .sc-pf { max-width: 100%; overflow: hidden; text-overflow: ellipsis; }
    .sc-liste[data-vue="grille"] .sc-fiche { margin-top: auto; padding-top: 10px; border-top: 1px solid var(--cx-ligne-douce); align-self: stretch; }

    .sc-aucun { padding: 28px; border-radius: 16px; background: #fff; color: var(--cx-gris); text-align: center; box-shadow: var(--cx-ombre); }

    @media (max-width: 767.98px) {
        .sc-carte { padding: 4px 14px 8px; }
        .sc-cat-sous { margin-left: 8px; padding-left: 12px; }
        .sc-structures, .sc-cat-sous .sc-structures, .sc-renommer, .sc-vide { margin-left: 0; }
        .sc-liste[data-vue="tableau"] .sc-structures li { grid-template-columns: minmax(0, 1fr) auto; row-gap: 6px; }
        .sc-vues { margin-left: 0; }
        .sc-sigle { grid-column: 1 / -1; }
    }
</style>

<div class="mrri-dashboard dashboard-super-admin">

    <?php $pageActive = 'categories'; require '../../includes/sidebar_super_admin.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Structures et catégories</strong>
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
                    <div class="mrri-breadcrumb"><a href="dashboard.php">Tableau de bord</a> / <span class="active">Structures et catégories</span></div>
                    <h1 class="mrri-page-title">Structures et catégories</h1>
                    <p class="mrri-page-description">Les structures de la plateforme, classées par catégorie. Ajoutez, renommez ou supprimez les catégories.</p>
                </div>
                <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-ajouter-categorie">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter une catégorie
                </button>
            </div>

            <?php if ($erreurHorsAjout): ?>
                <div class="mrri-alert mrri-alert-danger"><?= htmlspecialchars($erreur) ?></div>
            <?php endif; ?>

            <div class="sc-chiffres">
                <div class="sc-chiffre"><span>Structures</span><b><?= $nbStructuresTotal ?></b>
                    <small><?= $nbAvecPointFocal ?> avec un point focal</small></div>
                <div class="sc-chiffre"><span>Catégories principales</span><b><?= count($categoriesRacines) ?></b></div>
                <div class="sc-chiffre"><span>Sous-catégories</span><b><?= $nbSousCategoriesTotal ?></b></div>
                <div class="sc-chiffre"><span>Sans point focal</span><b><?= $nbStructuresTotal - $nbAvecPointFocal ?></b>
                    <small>À rattacher depuis « Créer un compte »</small></div>
            </div>

            <?php if (empty($categories)): ?>
                <div class="sc-aucun">
                    <strong>Aucune catégorie pour le moment</strong>
                    <p class="mb-0">Créez une première catégorie pour classer les structures.</p>
                </div>
            <?php else: ?>
                <div class="sc-barre">
                    <label class="sc-recherche">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Rechercher une structure ou une catégorie</span>
                        <input type="search" id="sc-recherche" placeholder="Rechercher une structure, un sigle, une catégorie…" autocomplete="off">
                    </label>
                    <span class="sc-resultat" id="sc-resultat" aria-live="polite"></span>
                    <span class="sc-vues" id="sc-vues"></span>
                </div>

                <div class="sc-liste" data-vues="structures-categories" data-vue="tableau" data-vues-place="#sc-vues">
                    <?php foreach ($categoriesRacines as $racine): ?>
                        <?php $idRacine = (int) $racine['id_cat']; ?>
                        <section class="sc-carte" data-sc-carte>
                            <?php $afficherCategorie($racine, $structuresParCategorie[$idRacine] ?? [], false, $jeton); ?>
                            <?php foreach ($sousCategories[$idRacine] ?? [] as $sous): ?>
                                <?php $afficherCategorie($sous, $structuresParCategorie[(int) $sous['id_cat']] ?? [], true, $jeton); ?>
                            <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                </div>
                <p class="sc-aucun" id="sc-aucun" hidden>Aucune structure ni catégorie ne correspond à cette recherche.</p>
            <?php endif; ?>

        </section>
    </main>
</div>

<script>
// Recherche instantanée : structures (nom, sigle, point focal) et noms de catégories
(function () {
    var champ = document.getElementById('sc-recherche');
    if (!champ) {
        return;
    }
    var resultat = document.getElementById('sc-resultat');
    var aucun = document.getElementById('sc-aucun');
    var cartes = document.querySelectorAll('[data-sc-carte]');

    function normaliser(texte) {
        return texte.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    champ.addEventListener('input', function () {
        var q = normaliser(champ.value.trim());
        var nbStructures = 0;
        var nbCartes = 0;

        cartes.forEach(function (carte) {
            var carteVisible = false;
            carte.querySelectorAll('[data-sc-cat]').forEach(function (cat) {
                var categorieTrouvee = q === '' || normaliser(cat.getAttribute('data-sc-nom')).indexOf(q) !== -1;
                var visibles = 0;
                cat.querySelectorAll('[data-sc-structure]').forEach(function (li) {
                    var ok = categorieTrouvee || normaliser(li.getAttribute('data-sc-texte')).indexOf(q) !== -1;
                    li.hidden = !ok;
                    visibles += ok ? 1 : 0;
                });
                var catVisible = categorieTrouvee || visibles > 0;
                cat.hidden = !catVisible;
                nbStructures += visibles;
                carteVisible = carteVisible || catVisible;
            });
            // Une sous-catégorie trouvée garde sa catégorie principale visible
            var principale = carte.querySelector('[data-sc-cat]');
            if (carteVisible && principale) {
                principale.hidden = false;
            }
            carte.hidden = !carteVisible;
            nbCartes += carteVisible ? 1 : 0;
        });

        aucun.hidden = nbCartes > 0;
        resultat.textContent = q === '' ? '' : nbStructures + ' structure' + (nbStructures > 1 ? 's' : '') + ' trouvée' + (nbStructures > 1 ? 's' : '');
    });
})();
</script>

<dialog class="mrri-modal" id="modal-ajouter-categorie" aria-labelledby="modal-ajouter-categorie-titre"<?= ($erreur && ($_POST['action'] ?? '') === 'ajouter') ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-ajouter-categorie-titre">Ajouter une catégorie</h2>
            <p class="mrri-modal-subtitle">Créez une catégorie principale ou une sous-catégorie.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if ($erreur && ($_POST['action'] ?? '') === 'ajouter'): ?>
            <div class="mrri-alert mrri-alert-danger"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form id="form-ajouter-categorie" action="" method="post">
            <input type="hidden" name="action" value="ajouter">
            <div class="mb-3">
                <label class="form-label" for="nom_cat">Nom de la catégorie</label>
                <input type="text" id="nom_cat" name="nom_cat" class="form-control" maxlength="150"
                       placeholder="Ex. : Autorité Administrative Indépendante" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="parent_id">Catégorie parente (facultatif)</label>
                <select id="parent_id" name="parent_id" class="form-select">
                    <option value="">Aucune — catégorie principale</option>
                    <?php foreach ($categoriesRacines as $racine): ?>
                        <option value="<?= (int) $racine['id_cat'] ?>"><?= htmlspecialchars($racine['nom_cat']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Une sous-catégorie apparaît sous sa catégorie parente dans le menu « Structures ».</div>
            </div>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf()) ?>">
        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-ajouter-categorie">Ajouter</button>
    </div>
</dialog>

<?php require '../../includes/footer_dashboard.php'; ?>