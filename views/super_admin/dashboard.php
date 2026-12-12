<?php
require_once '../../includes/auth.php';
require_once '../../config/database.php';
require_once '../../includes/flash.php';
require_once '../../includes/csrf.php';
require_once '../../includes/audit.php';
is_authenticated();
$token = generer_token_csrf();
if ($_SESSION['role'] !== 'super_admin') {
    redirection_vers_les_dashboards($_SESSION['role']);
    exit();
}

$struc = $db->prepare("SELECT nom_struc, id_struc, id_responsable FROM structure ORDER BY nom_struc");
$struc->execute();
$structures = $struc->fetchAll(PDO::FETCH_ASSOC);

$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

if (!verifier_token_csrf($_POST['csrf_token'] ?? null)) {
    exit('Requête invalide.');
}
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';
    $structure = filter_var($_POST['structure'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    // Structure choisie pour un point focal : doit exister et ne pas avoir déjà de responsable
    $structureChoisie = null;
    if ($role === 'point_focal' && $structure) {
        $verifStructure = $db->prepare("SELECT id_struc, id_responsable FROM structure WHERE id_struc = :id");
        $verifStructure->execute([':id' => $structure]);
        $structureChoisie = $verifStructure->fetch(PDO::FETCH_ASSOC);
    }

    // Vérification des champs
    if ($username === '' || $password === '') {

        $erreur = "Veuillez remplir tous les champs obligatoires.";

    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,20}$/', $username)) {

        // La colonne username fait 20 caractères : au-delà, MySQL tronquerait l'identifiant
        $erreur = "L'identifiant doit contenir de 3 à 20 caractères (lettres, chiffres, point, tiret ou tiret bas).";

    } elseif (mb_strlen($password) < 8) {

        $erreur = "Le mot de passe doit contenir au moins 8 caractères.";

    } elseif (!in_array($role, ['point_focal', 'agent_ministere', 'conseiller_membre'], true)) {

        // Liste blanche : on ne peut pas créer de super administrateur depuis ce formulaire
        $erreur = "Rôle invalide.";

    } elseif ($role === 'point_focal' && !$structureChoisie) {

        $erreur = "Veuillez sélectionner une structure pour le point focal.";

    } elseif ($role === 'point_focal' && !empty($structureChoisie['id_responsable'])) {

        $erreur = "Cette structure a déjà un point focal. Modifiez d'abord son rattachement dans « Gérer les comptes ».";

    } else {

        // Vérifier si le pseudo existe déjà
        $verification = $db->prepare("
            SELECT id 
            FROM utilisateurs 
            WHERE username = :username
            LIMIT 1
        ");

        $verification->execute([
            ':username' => $username
        ]);

        if ($verification->fetch()) {

            $erreur = "Ce nom d'utilisateur est déjà utilisé.";

        } else {

            try {

                // Compte + rattachement à la structure : tout ou rien
                $db->beginTransaction();

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt1 = $db->prepare("
                    INSERT INTO utilisateurs 
                    (username, password, role, doit_changer_mdp)
                    VALUES 
                    (:username, :password, :role, 1)
                ");

                $stmt1->execute([
                    ':username' => $username,
                    ':password' => $hashedPassword,
                    ':role' => $role
                ]);

                $nouvelId = $db->lastInsertId();

                // Si le compte est un point focal,
                // rattacher le compte à la structure
                if ($role === 'point_focal') {

                    $stmt2 = $db->prepare("
                        UPDATE structure 
                        SET id_responsable = :id
                        WHERE id_struc = :id_struc
                    ");

                    $stmt2->execute([
                        ':id' => $nouvelId,
                        ':id_struc' => $structure
                    ]);
                }

                $db->commit();

                $libelleStructure = null;
                foreach ($structures as $s) {
                    if ((int) $s['id_struc'] === (int) $structure) {
                        $libelleStructure = $s['nom_struc'];
                    }
                }
                journaliser($db, 'compte.creation', [
                    'cible_type' => 'utilisateur', 'cible_id' => $nouvelId, 'cible_libelle' => $username,
                    'details' => array_filter([
                        'Rôle' => AUDIT_ROLES[$role] ?? $role,
                        'Structure rattachée' => $role === 'point_focal' ? $libelleStructure : null,
                    ]),
                ]);
                definir_flash("Compte créé avec succès.");

                header("Location: dashboard.php");
                exit();
            } catch (PDOException $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                // Détail technique uniquement dans les logs
                error_log(
                    "Erreur création compte : " . $e->getMessage()
                );
                // Message destiné à l'utilisateur
                $erreur = "Impossible de créer le compte. Veuillez réessayer.";
            }
        }
    }
}

// Statistiques pour les cartes du tableau de bord
$nbStructures = count($structures);
$nbUtilisateurs = (int) $db->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn();
$nbCategories = (int) $db->query("SELECT COUNT(*) FROM categories")->fetchColumn();

// Répartition des comptes par rôle et structures dotées d'un point focal
$libellesRoles = [
    'point_focal' => ['Points focaux', 'vert'],
    'agent_ministere' => ['Agents du ministère', 'or'],
    'conseiller_membre' => ['Conseillers membres', 'bleu'],
    'super_admin' => ['Super administrateurs', 'nuit'],
];
$comptesParRole = array_fill_keys(array_keys($libellesRoles), 0);
foreach ($db->query("SELECT role, COUNT(*) AS n FROM utilisateurs GROUP BY role") as $ligne) {
    $comptesParRole[$ligne['role']] = (int) $ligne['n'];
}
$nbStrucAvecPf = count(array_filter($structures, static fn($s) => !empty($s['id_responsable'])));
$couverturePf = $nbStructures ? (int) round(100 * $nbStrucAvecPf / $nbStructures) : 0;

require '../../includes/header_dashboard.php';
?>

<div class="mrri-dashboard dashboard-super-admin">

  <?php $pageActive = 'dashboard'; require '../../includes/sidebar_super_admin.php'; ?>

    <main class="mrri-main">
        <header class="mrri-topbar">
            <div class="mrri-topbar-title">
                MRRI / <strong>Tableau de bord</strong>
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
                    <div class="mrri-breadcrumb">Espace professionnel / <span class="active">Tableau de bord</span></div>
                    <h1 class="mrri-page-title">Tableau de bord — Super administrateur</h1>
                    <p class="mrri-page-description">Gestion des comptes et des catégories de la plateforme</p>
                </div>
                <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-creer-compte">
                    <i class="bi bi-person-plus" aria-hidden="true"></i> Créer un compte
                </button>
            </div>

            <div class="mrri-stat-grid">
                <a href="gerer_compte.php" class="mrri-stat-card stat-or" aria-label="Comptes utilisateurs : <?= $nbUtilisateurs ?>. Gérer les comptes">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4" fill="currentColor" fill-opacity=".16"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </div>
                    <div class="mrri-stat-label">Comptes utilisateurs</div>
                    <div class="mrri-stat-value"><?= $nbUtilisateurs ?></div>
                </a>
                <a href="gerer_categories.php" class="mrri-stat-card stat-bleu" aria-label="Structures : <?= $nbStructures ?>. Voir les structures et leurs catégories">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20.5 7h-17z" fill="currentColor" fill-opacity=".16"/><path d="M3 21.5h18"/><path d="M4.5 18h15"/><path d="M6 18v-7.5"/><path d="M10 18v-7.5"/><path d="M14 18v-7.5"/><path d="M18 18v-7.5"/></svg>
                    </div>
                    <div class="mrri-stat-label">Structures</div>
                    <div class="mrri-stat-value"><?= $nbStructures ?></div>
                </a>
                <a href="gerer_categories.php" class="mrri-stat-card stat-vert" aria-label="Catégories : <?= $nbCategories ?>. Gérer les catégories">
                    <div class="mrri-stat-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z" fill="currentColor" fill-opacity=".16"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/></svg>
                    </div>
                    <div class="mrri-stat-label">Catégories</div>
                    <div class="mrri-stat-value"><?= $nbCategories ?></div>
                </a>
            </div>

            <div class="row g-4">
                <div class="col-12">
                    <div class="mrri-panel">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Actions rapides</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="cx-tuiles cx-tuiles-3">
                                <a href="gerer_compte.php" class="cx-tuile">
                                    <span class="cx-tuile-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4" fill="currentColor" fill-opacity=".16"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
                                    Gérer les comptes
                                </a>
                                <a href="gerer_categories.php" class="cx-tuile">
                                    <span class="cx-tuile-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z" fill="currentColor" fill-opacity=".16"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/></svg></span>
                                    Catégories
                                </a>
                                <a href="../public/catalogue.php" class="cx-tuile" target="_blank" rel="noopener">
                                    <span class="cx-tuile-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20.5 7h-17z" fill="currentColor" fill-opacity=".16"/><path d="M3 21.5h18"/><path d="M6 18v-7.5"/><path d="M10 18v-7.5"/><path d="M14 18v-7.5"/><path d="M18 18v-7.5"/></svg></span>
                                    Annuaire public
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="mrri-panel h-100">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Comptes par rôle</h2>
                        </div>
                        <div class="mrri-panel-body">
                            <ul class="cx-barres">
                                <?php foreach ($libellesRoles as $cleRole => [$libelleRole, $couleur]): ?>
                                    <?php $n = $comptesParRole[$cleRole]; ?>
                                    <li>
                                        <span><?= $libelleRole ?></span>
                                        <b><?= $n ?></b>
                                        <span class="cx-jauge cx-jauge-<?= $couleur ?>"><span style="width: <?= $nbUtilisateurs ? round(100 * $n / $nbUtilisateurs) : 0 ?>%"></span></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="mrri-panel h-100">
                        <div class="mrri-panel-header">
                            <h2 class="mrri-panel-title">Structures dotées d'un point focal</h2>
                            <span class="cx-pastille-pct"><?= $couverturePf ?> %</span>
                        </div>
                        <div class="mrri-panel-body">
                            <div class="cx-jauge" role="progressbar" aria-valuenow="<?= $couverturePf ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Structures avec point focal">
                                <span style="width: <?= $couverturePf ?>%"></span>
                            </div>
                            <p class="cx-note">
                                <?= $nbStrucAvecPf ?> structure(s) sur <?= $nbStructures ?> ont un point focal.
                                <?= $nbStructures - $nbStrucAvecPf ?> attendent encore un responsable : créez son compte avec le bouton « Créer un compte ».
                            </p>
                        </div>
                    </div>
                </div>
            </div>

        </section>
    </main>
</div>

<dialog class="mrri-modal" id="modal-creer-compte" aria-labelledby="modal-creer-compte-titre"<?= $erreur ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-creer-compte-titre">Créer un compte</h2>
            <p class="mrri-modal-subtitle">Ajoutez un point focal, un agent du ministère ou un conseiller membre.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if ($erreur): ?>
            <div class="mrri-alert mrri-alert-danger"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form action="" method="post" id="form-creer-compte">
            <?php $roleSaisi = $_POST['role'] ?? 'point_focal'; ?>
            <div class="mb-3">
                <label class="mrri-form-label" for="username">Identifiant</label>
                <input type="text" id="username" name="username" class="mrri-form-control"
                       required minlength="3" maxlength="20" pattern="[A-Za-z0-9._\-]{3,20}"
                       autocomplete="off" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                <div class="form-text">3 à 20 caractères : lettres, chiffres, point, tiret, tiret bas.</div>
            </div>
            <div class="mb-3">
                <label class="mrri-form-label" for="password">Mot de passe</label>
                <input type="password" id="password" name="password" class="mrri-form-control"
                       required minlength="8" autocomplete="new-password">
                <div class="form-text">8 caractères minimum.</div>
            </div>
            <div class="mb-3">
                <label class="mrri-form-label" for="role">Rôle</label>
                <select name="role" id="role" class="mrri-form-control">
                    <option value="point_focal" <?= $roleSaisi === 'point_focal' ? 'selected' : '' ?>>Point Focal</option>
                    <option value="agent_ministere" <?= $roleSaisi === 'agent_ministere' ? 'selected' : '' ?>>Agent Ministère</option>
                    <option value="conseiller_membre" <?= $roleSaisi === 'conseiller_membre' ? 'selected' : '' ?>>Conseiller Membre</option>
                </select>
            </div>
            <div class="mb-3" id="champ_structure" <?= $roleSaisi !== 'point_focal' ? 'style="display:none"' : '' ?>>
                <label class="mrri-form-label" for="structure">Structure rattachée</label>
                <select name="structure" id="structure" class="mrri-form-control">
                    <?php foreach ($structures as $s): ?>
                        <option value="<?= (int) $s['id_struc'] ?>" <?= !empty($s['id_responsable']) ? 'disabled' : '' ?>>
                            <?= htmlspecialchars($s['nom_struc']) ?><?= !empty($s['id_responsable']) ? ' — déjà un point focal' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generer_token_csrf()) ?>">
        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-creer-compte">Créer le compte</button>
    </div>
</dialog>

<script>
    let champStructure = document.getElementById('champ_structure');
    let role = document.getElementById('role');
    role.addEventListener('change', function() {
        champStructure.style.display = role.value === 'point_focal' ? 'block' : 'none';
    });
</script>

<?php require '../../includes/footer_dashboard.php'; ?>
