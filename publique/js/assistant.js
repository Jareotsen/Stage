/* =========================================================
   ASSISTANT IA — comportement du panneau de discussion
   Envoie la question en JSON au point d'accès PHP (data-point-acces)
   et affiche la réponse. La conversation est gardée en mémoire
   le temps de la page (pas de stockage dans le navigateur).
   ========================================================= */
(function () {
    'use strict';

    var panneau = document.getElementById('ia-panneau');
    if (!panneau) { return; }

    var lanceur = document.getElementById('ia-lanceur');
    var fil = document.getElementById('ia-fil');
    var formulaire = document.getElementById('ia-formulaire');
    var champ = document.getElementById('ia-question');
    var boutonEnvoyer = document.getElementById('ia-envoyer');
    var suggestions = document.getElementById('ia-suggestions');
    var contenuInitial = fil.innerHTML;

    var historique = []; // [{role: 'user'|'assistant', content: '...'}]
    var enCours = false;

    /* ---------- Ouverture / fermeture ---------- */
    function ouvrir() {
        panneau.hidden = false;
        lanceur.setAttribute('aria-expanded', 'true');
        champ.focus();
    }
    function fermer() {
        panneau.hidden = true;
        lanceur.setAttribute('aria-expanded', 'false');
        lanceur.focus();
    }
    lanceur.addEventListener('click', ouvrir);
    document.getElementById('ia-fermer').addEventListener('click', fermer);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !panneau.hidden) { fermer(); }
    });

    document.getElementById('ia-effacer').addEventListener('click', function () {
        if (enCours) { return; }
        historique = [];
        fil.innerHTML = contenuInitial;
        suggestions = document.getElementById('ia-suggestions');
        brancherSuggestions();
        champ.focus();
    });

    /* ---------- Mise en forme sûre de la réponse ----------
       1. on échappe TOUT le HTML (l'IA ne peut rien injecter),
       2. puis on reconnaît seulement **gras**, listes « - » / « 1. » et paragraphes. */
    function echapper(texte) {
        return texte.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function enLigne(texte) {
        return echapper(texte).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    }
    function miseEnForme(texte) {
        var html = '';
        var liste = null; // 'ul' | 'ol' | null
        var paragraphe = [];

        function fermerParagraphe() {
            if (paragraphe.length) { html += '<p>' + paragraphe.join('<br>') + '</p>'; paragraphe = []; }
        }
        function fermerListe() {
            if (liste) { html += '</' + liste + '>'; liste = null; }
        }

        texte.split(/\r?\n/).forEach(function (ligne) {
            var puce = ligne.match(/^\s*[-*•]\s+(.*)$/);
            var numero = ligne.match(/^\s*\d+[.)]\s+(.*)$/);
            var titre = ligne.match(/^\s*#{1,6}\s+(.*)$/);
            if (puce || numero) {
                fermerParagraphe();
                var type = puce ? 'ul' : 'ol';
                if (liste !== type) { fermerListe(); html += '<' + type + '>'; liste = type; }
                html += '<li>' + enLigne((puce || numero)[1]) + '</li>';
            } else if (ligne.trim() === '') {
                fermerParagraphe();
                fermerListe();
            } else {
                fermerListe();
                paragraphe.push(titre ? '<strong>' + enLigne(titre[1]) + '</strong>' : enLigne(ligne));
            }
        });
        fermerParagraphe();
        fermerListe();
        return html;
    }

    /* ---------- Affichage des messages ---------- */
    function ajouterMessage(type, contenu) {
        var bulle = document.createElement('div');
        bulle.className = 'ia-message ia-message-' + type;
        if (type === 'assistant') {
            bulle.innerHTML = miseEnForme(contenu);
        } else {
            bulle.textContent = contenu;
        }
        fil.appendChild(bulle);
        fil.scrollTop = fil.scrollHeight;
        return bulle;
    }
    function afficherReflexion() {
        var bulle = document.createElement('div');
        bulle.className = 'ia-message ia-message-assistant ia-reflexion';
        bulle.setAttribute('aria-label', "L'assistant rédige sa réponse");
        bulle.innerHTML = '<span></span><span></span><span></span>';
        fil.appendChild(bulle);
        fil.scrollTop = fil.scrollHeight;
        return bulle;
    }

    /* ---------- Envoi d'une question ---------- */
    function envoyer(question) {
        question = question.trim();
        if (!question || enCours) { return; }
        enCours = true;
        boutonEnvoyer.disabled = true;
        if (suggestions) { suggestions.remove(); suggestions = null; }

        ajouterMessage('utilisateur', question);
        champ.value = '';
        ajusterHauteur();
        var reflexion = afficherReflexion();

        fetch(panneau.getAttribute('data-point-acces'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({
                question: question,
                historique: historique,
                csrf_token: panneau.getAttribute('data-csrf')
            })
        })
            .then(function (r) {
                return r.json().catch(function () {
                    throw new Error('Réponse illisible du serveur (code ' + r.status + ').');
                });
            })
            .then(function (donnees) {
                reflexion.remove();
                if (donnees.erreur) {
                    ajouterMessage('erreur', donnees.erreur);
                    return;
                }
                ajouterMessage('assistant', donnees.reponse);
                historique.push({ role: 'user', content: question });
                historique.push({ role: 'assistant', content: donnees.reponse });
            })
            .catch(function (erreur) {
                reflexion.remove();
                ajouterMessage('erreur', erreur.message || 'Erreur de connexion au serveur.');
            })
            .finally(function () {
                enCours = false;
                boutonEnvoyer.disabled = false;
                champ.focus();
            });
    }

    formulaire.addEventListener('submit', function (e) {
        e.preventDefault();
        envoyer(champ.value);
    });
    // Entrée = envoyer ; Maj + Entrée = retour à la ligne
    champ.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            envoyer(champ.value);
        }
    });

    // La zone de saisie grandit avec le texte
    function ajusterHauteur() {
        champ.style.height = 'auto';
        champ.style.height = Math.min(champ.scrollHeight, 120) + 'px';
    }
    champ.addEventListener('input', ajusterHauteur);

    function brancherSuggestions() {
        if (!suggestions) { return; }
        suggestions.querySelectorAll('.ia-suggestion').forEach(function (bouton) {
            bouton.addEventListener('click', function () { envoyer(bouton.textContent); });
        });
    }
    brancherSuggestions();
})();
