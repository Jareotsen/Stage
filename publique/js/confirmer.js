/* =========================================================
   FENÊTRE DE CONFIRMATION AUX COULEURS DE LA PLATEFORME
   Remplace window.confirm(), dont l'apparence (« localhost indique »)
   ne peut pas être modifiée.

   1. Sur un formulaire (cas le plus courant) :
        <form ... data-confirmer="Supprimer ce document ?"
                  data-confirmer-titre="Supprimer le document"     (facultatif)
                  data-confirmer-bouton="Supprimer"                (facultatif, « Confirmer » par défaut)
                  data-confirmer-type="danger">                    (facultatif : bouton rouge)
      Les mêmes attributs peuvent être mis sur un BOUTON d'envoi :
      ils sont alors prioritaires (ex. « Valider » et « Rejeter » dans le même formulaire).

   2. Depuis un script :
        mrriConfirmer({ titre, message, bouton, type }).then(function (ok) { ... });
   ========================================================= */
(function () {
    'use strict';

    var fenetre = null;
    var resoudre = null;

    var ICONES = {
        normal: 'bi-question-lg',
        danger: 'bi-exclamation-triangle'
    };

    /* Fenêtre créée une seule fois, au premier besoin */
    function construire() {
        fenetre = document.createElement('dialog');
        fenetre.className = 'mrri-confirm';
        fenetre.setAttribute('aria-labelledby', 'mrri-confirm-titre');
        fenetre.setAttribute('aria-describedby', 'mrri-confirm-message');
        fenetre.innerHTML =
            '<div class="mrri-confirm-corps">' +
                '<span class="mrri-confirm-icone" aria-hidden="true"><i class="bi"></i></span>' +
                '<div>' +
                    '<h2 class="mrri-confirm-titre" id="mrri-confirm-titre"></h2>' +
                    '<p class="mrri-confirm-message" id="mrri-confirm-message"></p>' +
                '</div>' +
            '</div>' +
            '<div class="mrri-confirm-actions">' +
                '<button type="button" class="mrri-confirm-btn mrri-confirm-annuler">Annuler</button>' +
                '<button type="button" class="mrri-confirm-btn mrri-confirm-valider"></button>' +
            '</div>';
        document.body.appendChild(fenetre);

        fenetre.querySelector('.mrri-confirm-annuler').addEventListener('click', function () { fermer(false); });
        fenetre.querySelector('.mrri-confirm-valider').addEventListener('click', function () { fermer(true); });
        // Touche Échap : réponse « non »
        fenetre.addEventListener('cancel', function (e) { e.preventDefault(); fermer(false); });
        // Clic sur le fond sombre (en dehors de la fenêtre) : réponse « non »
        fenetre.addEventListener('click', function (e) {
            if (e.target === fenetre) {
                var r = fenetre.getBoundingClientRect();
                var dehors = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
                if (dehors) { fermer(false); }
            }
        });
    }

    function fermer(reponse) {
        if (!fenetre || !fenetre.open) { return; }
        fenetre.close();
        document.body.classList.remove('mrri-confirm-ouverte');
        if (resoudre) { var r = resoudre; resoudre = null; r(reponse); }
    }

    /* Ouvre la fenêtre ; la promesse donne true (Confirmer) ou false (Annuler) */
    function mrriConfirmer(options) {
        options = options || {};
        var message = options.message || 'Confirmer cette action ?';

        // Navigateur trop ancien pour <dialog> : on garde la boîte classique
        if (typeof HTMLDialogElement !== 'function') {
            return Promise.resolve(window.confirm(message));
        }
        if (!fenetre) { construire(); }
        if (resoudre) { fermer(false); }   // une seule demande à la fois

        var danger = options.type === 'danger';
        fenetre.classList.toggle('danger', danger);
        fenetre.querySelector('.mrri-confirm-icone i').className = 'bi ' + (danger ? ICONES.danger : ICONES.normal);
        // textContent : le message est affiché tel quel, jamais interprété comme du HTML
        fenetre.querySelector('.mrri-confirm-titre').textContent = options.titre || 'Confirmation';
        fenetre.querySelector('.mrri-confirm-message').textContent = message;
        fenetre.querySelector('.mrri-confirm-valider').textContent = options.bouton || 'Confirmer';

        return new Promise(function (resolve) {
            resoudre = resolve;
            fenetre.showModal();
            document.body.classList.add('mrri-confirm-ouverte');
            // Action risquée : le focus va sur « Annuler » (Entrée ne supprime pas par erreur)
            fenetre.querySelector(danger ? '.mrri-confirm-annuler' : '.mrri-confirm-valider').focus();
        });
    }
    window.mrriConfirmer = mrriConfirmer;

    /* Formulaires portant data-confirmer (sur le formulaire ou sur le bouton cliqué) */
    document.addEventListener('submit', function (e) {
        var formulaire = e.target;
        var bouton = e.submitter || null;

        // Deuxième passage, après « Confirmer » : on laisse partir l'envoi
        if (formulaire.dataset.mrriConfirme === '1') {
            delete formulaire.dataset.mrriConfirme;
            return;
        }

        var source = (bouton && bouton.hasAttribute('data-confirmer')) ? bouton
            : (formulaire.hasAttribute('data-confirmer') ? formulaire : null);
        if (!source) { return; }

        e.preventDefault();
        mrriConfirmer({
            message: source.getAttribute('data-confirmer'),
            titre: source.getAttribute('data-confirmer-titre'),
            bouton: source.getAttribute('data-confirmer-bouton'),
            type: source.getAttribute('data-confirmer-type')
        }).then(function (ok) {
            if (!ok) { return; }
            formulaire.dataset.mrriConfirme = '1';
            // requestSubmit(bouton) garde le name/value du bouton cliqué (ex. action=valider)
            if (typeof formulaire.requestSubmit === 'function') {
                formulaire.requestSubmit(bouton && bouton.form === formulaire ? bouton : undefined);
            } else {
                if (bouton && bouton.name) {
                    var cache = document.createElement('input');
                    cache.type = 'hidden';
                    cache.name = bouton.name;
                    cache.value = bouton.value;
                    formulaire.appendChild(cache);
                }
                formulaire.submit();
            }
        });
    });
})();
