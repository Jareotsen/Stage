/*
 * Squelettes de chargement.
 *
 * 1. Entre deux pages : dès qu'une navigation commence (lien, formulaire, tri…),
 *    la zone de contenu est recouverte d'un squelette animé jusqu'à l'arrivée
 *    de la page suivante. Le menu latéral et l'en-tête restent visibles.
 * 2. Images : les vignettes chargées en différé affichent un fond animé
 *    tant qu'elles ne sont pas arrivées.
 */
(function () {
    'use strict';

    var html = document.documentElement;
    html.classList.add('sq-js');

    /* ---------- 2. Images en cours de chargement ---------- */

    function suivreImage(img) {
        var cadre = img.parentElement;
        if (!cadre || cadre.children.length !== 1) {
            return;
        }
        if (img.complete && img.naturalWidth > 0) {
            return;
        }
        cadre.classList.add('sq-media');
        img.classList.add('sq-media-img');
        function fini() {
            cadre.classList.remove('sq-media');
            img.classList.remove('sq-media-img');
        }
        img.addEventListener('load', fini, { once: true });
        img.addEventListener('error', fini, { once: true });
    }

    document.querySelectorAll('img[loading="lazy"]').forEach(suivreImage);

    // Résultats remplacés sans recharger la page (publique/js/zones.js)
    document.addEventListener('mrri:contenu', function (e) {
        (e.detail && e.detail.racines || []).forEach(function (racine) {
            racine.querySelectorAll('img[loading="lazy"]').forEach(suivreImage);
        });
    });

    /* ---------- 1. Squelette entre deux pages ---------- */

    var EXTENSIONS_FICHIERS = /\.(pdf|docx?|xlsx?|csv|txt|zip|png|jpe?g|gif|webp)(\?|#|$)/i;
    var DUREE_MAX = 15000; // sécurité : retrait si la page ne change pas (téléchargement…)

    var squelette = null;
    var minuterieSecurite = null;
    var navigationIgnoree = false;

    function zoneContenu() {
        return document.querySelector('.mrri-content')
            || document.querySelector('main')
            || document.body;
    }

    function fondDe(element) {
        var el = element;
        while (el && el !== document.documentElement) {
            var fond = window.getComputedStyle(el).backgroundColor;
            if (fond && fond !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(fond)) {
                return fond;
            }
            el = el.parentElement;
        }
        return '#ffffff';
    }

    function bloc(classe) {
        var span = document.createElement('span');
        span.className = 'sq-bloc ' + classe;
        return span;
    }

    function construire() {
        var racine = document.createElement('div');
        racine.className = 'sq-page';
        racine.setAttribute('role', 'status');
        racine.setAttribute('aria-live', 'polite');

        var lecteur = document.createElement('span');
        lecteur.className = 'visually-hidden';
        lecteur.textContent = 'Chargement de la page…';
        racine.appendChild(lecteur);

        var entete = document.createElement('div');
        entete.className = 'sq-entete';
        entete.appendChild(bloc('sq-fil'));
        entete.appendChild(bloc('sq-titre'));
        entete.appendChild(bloc('sq-texte'));
        racine.appendChild(entete);

        var cartes = document.createElement('div');
        cartes.className = 'sq-cartes';
        for (var i = 0; i < 4; i++) {
            var carte = document.createElement('div');
            carte.className = 'sq-carte';
            carte.appendChild(bloc('sq-rond'));
            carte.appendChild(bloc('sq-ligne'));
            carte.appendChild(bloc('sq-ligne sq-court'));
            cartes.appendChild(carte);
        }
        racine.appendChild(cartes);

        var panneau = document.createElement('div');
        panneau.className = 'sq-panneau';
        panneau.appendChild(bloc('sq-ligne sq-sous-titre'));
        for (var j = 0; j < 5; j++) {
            var rangee = document.createElement('div');
            rangee.className = 'sq-rangee';
            rangee.appendChild(bloc('sq-ligne'));
            rangee.appendChild(bloc('sq-ligne sq-court'));
            rangee.appendChild(bloc('sq-pastille'));
            panneau.appendChild(rangee);
        }
        racine.appendChild(panneau);

        return racine;
    }

    function afficher() {
        if (squelette) {
            return;
        }
        var zone = zoneContenu();
        var rect = zone.getBoundingClientRect();

        squelette = construire();
        squelette.style.left = Math.max(rect.left, 0) + 'px';
        squelette.style.width = Math.min(rect.width, window.innerWidth) + 'px';
        squelette.style.top = Math.max(rect.top, 0) + 'px';
        squelette.style.background = fondDe(zone);

        // Une fenêtre modale ouverte passerait au-dessus : on la referme
        document.querySelectorAll('dialog[open]').forEach(function (d) { d.close(); });

        zone.setAttribute('aria-busy', 'true');
        document.body.appendChild(squelette);

        clearTimeout(minuterieSecurite);
        minuterieSecurite = setTimeout(masquer, DUREE_MAX);
    }

    function masquer() {
        clearTimeout(minuterieSecurite);
        if (squelette) {
            squelette.remove();
            squelette = null;
        }
        zoneContenu().removeAttribute('aria-busy');
    }

    // Liens qui ne quittent pas la page : téléchargements, nouvel onglet, ancres, mailto…
    document.addEventListener('click', function (e) {
        var lien = e.target.closest ? e.target.closest('a[href]') : null;
        if (!lien) {
            return;
        }
        var href = lien.getAttribute('href') || '';
        var url;
        try { url = new URL(lien.href, window.location.href); } catch (err) { return; }

        var ignorer = e.defaultPrevented
            || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey
            || (lien.target && lien.target !== '_self')
            || lien.hasAttribute('download')
            || href.charAt(0) === '#'
            || /^(mailto|tel|javascript):/i.test(href)
            || url.origin !== window.location.origin
            || EXTENSIONS_FICHIERS.test(url.pathname)
            || /telecharger|export/i.test(url.pathname + url.search)
            || (url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== '');

        if (ignorer) {
            navigationIgnoree = true;
            setTimeout(function () { navigationIgnoree = false; }, 0);
        }
    }, true);

    // Formulaires qui ouvrent un nouvel onglet ou téléchargent un fichier
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var cible = form.getAttribute('target');
        var action = form.getAttribute('action') || '';
        if ((cible && cible !== '_self') || /telecharger|export/i.test(action) || form.hasAttribute('data-sans-squelette')) {
            navigationIgnoree = true;
            setTimeout(function () { navigationIgnoree = false; }, 0);
        }
    }, true);

    // Toute navigation (lien, formulaire, form.submit() d'un tri, location…) passe par ici
    window.addEventListener('beforeunload', function () {
        if (navigationIgnoree) {
            return;
        }
        window.requestAnimationFrame(afficher);
    });

    // Retour arrière depuis le cache du navigateur : la page revient telle quelle
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            masquer();
        }
    });
})();
