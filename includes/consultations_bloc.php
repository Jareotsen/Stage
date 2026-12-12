<?php
/*
 * Bloc d'affichage partagé (liste + bouton Fermer ; formulaire de création dans une fenêtre modale).
 * Variables attendues, définies par la page qui l'inclut :
 *   $consultations   tableau des consultations à lister
 *   $token           jeton CSRF
 *   $erreur          message d'erreur du formulaire (ou null)
 *   $saisie          valeurs saisies (titre, contenu, theme, date_fermeture)
 *   $titreFormulaire texte du titre du formulaire
 *   $afficherPortee  true pour afficher la colonne "Portée" (agent)
 *   $formulaireActif false pour masquer le formulaire (ex. point focal sans structure)
 *   $lienDetail      (facultatif) début du lien « Voir », complété par l'id ; par défaut la page publique
 */

/**
 * @var array       $consultations
 * @var string      $token
 * @var string|null $erreur
 * @var array       $saisie
 * @var string      $titreFormulaire
 * @var bool        $afficherPortee
 * @var bool        $formulaireActif
 */
?>
<style>
    .cg-champ { margin-bottom: 14px; }
    .cg-champ label { display: block; font-weight: 600; font-size: .85rem; margin-bottom: 4px; }
    .cg-champ input, .cg-champ textarea, .cg-champ select { width: 100%; padding: 9px 12px; border: 1px solid #E4E7EC; border-radius: 8px; font-size: .9rem; background: #fff; }
    .cg-champ input:focus, .cg-champ textarea:focus, .cg-champ select:focus { outline: none; border-color: #1B3FAE; box-shadow: 0 0 0 3px rgba(27,63,174,.14); }
    .cg-aide { font-size: .78rem; color: #667085; margin-top: 3px; }
    .cg-table { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .cg-table th { text-align: left; padding: 10px 12px; background: #F5F7FA; color: #667085; font-size: .72rem; text-transform: uppercase; border-bottom: 1px solid #E4E7EC; white-space: nowrap; }
    .cg-table td { padding: 12px; border-bottom: 1px solid #E4E7EC; vertical-align: middle; }
    .cg-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: .7rem; font-weight: 700; }
    .cg-badge.ouverte { background: #E5F5EC; color: #0B6B3A; }
    .cg-badge.fermee { background: #EEF1F2; color: #667085; }
    .cg-badge.generale { background: #E8EDFB; color: #1B3FAE; }
    .cg-badge.structure { background: #E5F5EC; color: #0B6B3A; }
    .cg-badge.theme { background: #FFF4DB; color: #8A5A00; }
    .cg-btn-fermer { padding: 6px 14px; border: 1px solid #c0392b; border-radius: 6px; background: #fff; color: #c0392b; font-weight: 700; font-size: .78rem; cursor: pointer; }
    .cg-btn-fermer:hover { background: #c0392b; color: #fff; }
    .cg-lien { color: #1B3FAE; font-weight: 600; font-size: .8rem; margin-right: 10px; }
</style>

<?php if ($formulaireActif): ?>
<dialog class="mrri-modal" id="modal-nouvelle-consultation" aria-labelledby="modal-nouvelle-consultation-titre"<?= !empty($erreur) ? ' data-ouvrir' : '' ?>>
    <div class="mrri-modal-header">
        <div>
            <h2 class="mrri-modal-title" id="modal-nouvelle-consultation-titre"><?= echapper($titreFormulaire) ?></h2>
            <p class="mrri-modal-subtitle">Renseignez les informations de la consultation à publier.</p>
        </div>
        <button type="button" class="mrri-modal-close" data-mrri-modal-close aria-label="Fermer">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mrri-modal-body">
        <?php if (!empty($erreur)): ?>
            <div class="mrri-alert mrri-alert-danger"><?= echapper($erreur) ?></div>
        <?php endif; ?>

        <form action="" method="post" enctype="multipart/form-data" id="form-nouvelle-consultation">
            <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
            <input type="hidden" name="action" value="creer">

            <div class="cg-champ">
                <label for="titre">Titre</label>
                <input type="text" id="titre" name="titre" required maxlength="255"
                       value="<?= echapper($saisie['titre']) ?>">
            </div>

            <div class="cg-champ">
                <label for="contenu">Contenu</label>
                <textarea id="contenu" name="contenu" rows="6" required minlength="10"><?= echapper($saisie['contenu']) ?></textarea>
                <div class="cg-aide">Présentez le sujet et ce que vous attendez des citoyens.</div>
            </div>

            <div class="cg-champ">
                <label for="theme">Thème</label>
                <select id="theme" name="theme" required>
                    <option value="">— Choisir un thème —</option>
                    <?php foreach (THEMES_CONSULTATION as $cleTheme => $libelleTheme): ?>
                        <option value="<?= $cleTheme ?>" <?= $saisie['theme'] === $cleTheme ? 'selected' : '' ?>><?= $libelleTheme ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="cg-aide">Les citoyens peuvent filtrer les consultations par thème.</div>
            </div>

            <div class="cg-champ">
                <label for="date_fermeture">Date de fermeture (facultative)</label>
                <input type="date" id="date_fermeture" name="date_fermeture"
                       min="<?= date('Y-m-d') ?>" value="<?= echapper($saisie['date_fermeture']) ?>">
                <div class="cg-aide">Sans date, la consultation reste ouverte jusqu'à sa clôture manuelle.</div>
            </div>

            <div class="cg-champ">
                <label for="documents">Documents à joindre (facultatif)</label>
                <input type="file" id="documents" name="documents[]" multiple
                       accept=".pdf,.doc,.docx,.txt">
                <div class="cg-aide">
                    <i class="bi bi-globe2" aria-hidden="true"></i>
                    Visibles et téléchargeables par tous les citoyens. PDF, Word ou texte ·
                    10 Mo par fichier, 20 Mo au total. Le nom du fichier sert de titre.
                </div>
            </div>
        </form>
    </div>
    <div class="mrri-modal-footer">
        <button type="button" class="mrri-btn mrri-btn-outline" data-mrri-modal-close>Annuler</button>
        <button type="submit" class="mrri-btn mrri-btn-primary" form="form-nouvelle-consultation">Publier la consultation</button>
    </div>
</dialog>
<?php endif; ?>

<div class="row g-4">

    <div class="col-12">
        <div class="mrri-panel">
            <div class="mrri-panel-header">
                <h2 class="mrri-panel-title">Consultations (<?= count($consultations) ?>)</h2>
                <?php if ($formulaireActif): ?>
                    <button type="button" class="mrri-btn mrri-btn-primary" data-mrri-modal="modal-nouvelle-consultation">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> <?= echapper($titreFormulaire) ?>
                    </button>
                <?php endif; ?>
            </div>
            <div class="mrri-panel-body" style="overflow-x:auto;">
                <?php if (empty($consultations)): ?>
                    <p class="mrri-page-description">Aucune consultation pour le moment.</p>
                <?php else: ?>
                    <div class="mrri-vues-liste" data-vues="consultations-gestion" data-vue="tableau">
                    <table class="cg-table">
                        <thead>
                            <tr>
                                <th>Titre</th>
                                <th>Thème</th>
                                <?php if ($afficherPortee): ?><th>Portée</th><?php endif; ?>
                                <th>Statut</th>
                                <th>Fermeture</th>
                                <th>Contrib.</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($consultations as $c): ?>
                                <?php $ouverte = consultationEstOuverte($c); ?>
                                <tr>
                                    <td><strong><?= echapper($c['titre']) ?></strong></td>
                                    <td><span class="cg-badge theme"><?= libelleTheme($c['theme']) ?></span></td>
                                    <?php if ($afficherPortee): ?>
                                        <td>
                                            <?php if (empty($c['id_structure'])): ?>
                                                <span class="cg-badge generale">Générale</span>
                                            <?php else: ?>
                                                <span class="cg-badge structure"><?= echapper($c['nom_struc']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="cg-badge <?= $ouverte ? 'ouverte' : 'fermee' ?>">
                                            <?= $ouverte ? 'Ouverte' : 'Fermée' ?>
                                        </span>
                                    </td>
                                    <td><?= !empty($c['date_fermeture']) ? formaterDateFr($c['date_fermeture']) : '—' ?></td>
                                    <td><?= (int) $c['nb_contributions'] ?></td>
                                    <td style="white-space:nowrap;">
                                        <a class="cg-lien" href="<?= echapper(($lienDetail ?? '../public/consultation_detail.php?id=') . (int) $c['id_consultation']) ?>">Voir</a>
                                        <a class="cg-lien" href="documents_consultation.php?id=<?= (int) $c['id_consultation'] ?>">Documents (<?= (int) $c['nb_documents'] ?>)</a>
                                        <?php if ($ouverte): ?>
                                            <form action="" method="post" style="display:inline;"
                                                  data-confirmer-titre="Fermer la consultation ?" data-confirmer="Plus aucune contribution ni aucun vote ne sera possible." data-confirmer-bouton="Fermer" data-confirmer-type="danger">
                                                <input type="hidden" name="csrf_token" value="<?= echapper($token) ?>">
                                                <input type="hidden" name="action" value="fermer">
                                                <input type="hidden" name="id_consultation" value="<?= (int) $c['id_consultation'] ?>">
                                                <button type="submit" class="cg-btn-fermer">Fermer</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>