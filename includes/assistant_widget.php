<?php
/* =========================================================
   PANNEAU DE DISCUSSION DE L'ASSISTANT IA
   À inclure dans une page du dashboard, avant le footer :
       $assistantPointAcces = 'assistant_stats.php';
       $assistantSuggestions = ['Question 1', 'Question 2'];
       require '../../includes/assistant_widget.php';
   Le comportement est dans publique/js/assistant.js.
   ========================================================= */
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/assistant_ia.php';

$assistantPointAcces ??= 'assistant_stats.php';
$assistantTitre ??= 'Assistant statistiques';
$assistantSuggestions ??= [];
$assistantVersion = static fn(string $f): int => (int) @filemtime(__DIR__ . '/../publique/' . $f);
?>
<link rel="stylesheet" href="../../publique/css/assistant.css?v=<?= $assistantVersion('css/assistant.css') ?>">

<button type="button" class="ia-lanceur" id="ia-lanceur" aria-controls="ia-panneau" aria-expanded="false">
    <i class="bi bi-stars" aria-hidden="true"></i>
    <span>Assistant IA</span>
</button>

<section class="ia-panneau" id="ia-panneau" role="dialog" aria-labelledby="ia-titre" hidden
         data-point-acces="<?= htmlspecialchars($assistantPointAcces, ENT_QUOTES, 'UTF-8') ?>"
         data-csrf="<?= htmlspecialchars(generer_token_csrf(), ENT_QUOTES, 'UTF-8') ?>">
    <header class="ia-entete">
        <div>
            <h2 class="ia-titre" id="ia-titre"><i class="bi bi-stars" aria-hidden="true"></i> <?= htmlspecialchars($assistantTitre, ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="ia-sous-titre">Analyse les chiffres de cette page. Aucune donnée personnelle n'est transmise.</p>
        </div>
        <div class="ia-actions-entete">
            <button type="button" class="ia-bouton-icone" id="ia-effacer" title="Nouvelle conversation" aria-label="Nouvelle conversation">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            </button>
            <button type="button" class="ia-bouton-icone" id="ia-fermer" title="Fermer" aria-label="Fermer l'assistant">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
    </header>

    <div class="ia-fil" id="ia-fil" aria-live="polite">
        <?php if (!ia_est_configuree()): ?>
            <div class="ia-alerte">
                <strong>Assistant non configuré.</strong> Copiez <code>config/ia.local.example.php</code>
                en <code>config/ia.local.php</code> et renseignez la clé API.
            </div>
        <?php endif; ?>
        <div class="ia-message ia-message-assistant">
            Bonjour ! Posez-moi une question sur la participation aux consultations :
            tendances, profil des participants, modération, comparaison entre consultations…
        </div>
        <?php if ($assistantSuggestions): ?>
            <div class="ia-suggestions" id="ia-suggestions">
                <?php foreach ($assistantSuggestions as $suggestion): ?>
                    <button type="button" class="ia-suggestion"><?= htmlspecialchars($suggestion, ENT_QUOTES, 'UTF-8') ?></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <form class="ia-formulaire" id="ia-formulaire">
        <label for="ia-question" class="visually-hidden">Votre question</label>
        <textarea id="ia-question" rows="1" maxlength="1000" placeholder="Posez votre question…" required></textarea>
        <button type="submit" class="ia-envoyer" id="ia-envoyer" aria-label="Envoyer">
            <i class="bi bi-send-fill" aria-hidden="true"></i>
        </button>
    </form>
    <p class="ia-avertissement">Réponses générées par IA : vérifiez les chiffres importants dans le tableau.</p>
</section>

<script src="../../publique/js/assistant.js?v=<?= $assistantVersion('js/assistant.js') ?>"></script>
