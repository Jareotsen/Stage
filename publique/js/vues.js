/*
 * Affichage « Grille / Tableau » des listes longues.
 *
 * Sur l'élément qui contient la liste :
 *   data-vues="cle"            active le sélecteur ; la clé mémorise le choix (localStorage)
 *   data-vue="grille|tableau"  affichage par défaut
 *   data-vues-place="#sel"     (facultatif) où placer le sélecteur ; par défaut dans
 *                              l'en-tête du panneau .mrri-panel, sinon juste au-dessus de la liste
 *
 * Si l'élément contient un <table>, chaque cellule reçoit le libellé de sa colonne
 * (data-label) pour l'affichage en cartes.
 */
(function () {
    'use strict';

    var VUES = {
        grille: {
            libelle: 'Grille',
            icone: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>'
        },
        tableau: {
            libelle: 'Tableau',
            icone: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M3 15h18M9 10v10"/></svg>'
        }
    };

    function lire(cle) {
        try { return window.localStorage.getItem('mrri-vue:' + cle); } catch (e) { return null; }
    }

    function ecrire(cle, vue) {
        try { window.localStorage.setItem('mrri-vue:' + cle, vue); } catch (e) { /* stockage indisponible */ }
    }

    // Libellé de colonne sur chaque cellule (affichage en cartes)
    function etiqueter(table) {
        var entetes = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
            return th.textContent.replace(/\s+/g, ' ').trim();
        });
        table.querySelectorAll('tbody tr').forEach(function (ligne) {
            var colonne = 0;
            Array.prototype.forEach.call(ligne.children, function (cellule) {
                var libelle = entetes[colonne] || '';
                cellule.setAttribute('data-label', libelle);
                if (libelle === '' || /^actions?$/i.test(libelle)) {
                    cellule.classList.add('mrri-vues-actions');
                }
                colonne += parseInt(cellule.getAttribute('colspan') || '1', 10);
            });
        });
    }

    function placer(cible, groupe) {
        var selecteur = cible.getAttribute('data-vues-place');
        var conteneur = selecteur ? document.querySelector(selecteur) : null;

        if (!conteneur) {
            var panneau = cible.closest('.mrri-panel');
            var entete = panneau ? panneau.querySelector('.mrri-panel-header') : null;
            var titre = entete ? entete.querySelector('.mrri-panel-title') : null;
            if (titre) {
                titre.insertAdjacentElement('afterend', groupe);
                return;
            }
            if (entete) {
                entete.appendChild(groupe);
                return;
            }
        }

        if (conteneur) {
            conteneur.appendChild(groupe);
            return;
        }

        var barre = document.createElement('div');
        barre.className = 'mrri-vues-barre';
        barre.appendChild(groupe);
        cible.parentNode.insertBefore(barre, cible);
    }

    var compteur = 0;

    function preparer(cible) {
        if (cible.hasAttribute('data-vues-pret')) {
            return;
        }
        cible.setAttribute('data-vues-pret', '');
        var index = compteur++;
        var cle = cible.getAttribute('data-vues') || 'liste';
        var table = cible.querySelector('table');
        if (table) {
            cible.classList.add('mrri-vues-table');
            etiqueter(table);
        }
        if (!cible.id) {
            cible.id = 'mrri-vues-' + cle + '-' + index;
        }

        var vue = lire(cle);
        if (!VUES[vue]) {
            vue = VUES[cible.getAttribute('data-vue')] ? cible.getAttribute('data-vue') : 'tableau';
        }

        var groupe = document.createElement('div');
        groupe.className = 'mrri-vues';
        groupe.setAttribute('role', 'group');
        groupe.setAttribute('aria-label', "Mode d'affichage");

        var boutons = Object.keys(VUES).map(function (nom) {
            var bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.setAttribute('data-vue', nom);
            bouton.setAttribute('aria-controls', cible.id);
            bouton.title = 'Affichage en ' + VUES[nom].libelle.toLowerCase();
            bouton.innerHTML = VUES[nom].icone + '<span>' + VUES[nom].libelle + '</span>';
            groupe.appendChild(bouton);
            return bouton;
        });

        function appliquer(nouvelle) {
            cible.setAttribute('data-vue', nouvelle);
            boutons.forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-vue') === nouvelle ? 'true' : 'false');
            });
        }

        boutons.forEach(function (bouton) {
            bouton.addEventListener('click', function () {
                var nouvelle = bouton.getAttribute('data-vue');
                if (nouvelle === cible.getAttribute('data-vue')) {
                    return;
                }
                ecrire(cle, nouvelle);
                var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                // Passage animé d'un affichage à l'autre quand le navigateur le permet
                if (document.startViewTransition && !reduit) {
                    document.documentElement.classList.add('mrri-vt-vue');
                    var transition = document.startViewTransition(function () { appliquer(nouvelle); });
                    transition.finished.then(function () {
                        document.documentElement.classList.remove('mrri-vt-vue');
                    }, function () {
                        document.documentElement.classList.remove('mrri-vt-vue');
                    });
                } else {
                    appliquer(nouvelle);
                }
            });
        });

        appliquer(vue);
        placer(cible, groupe);
    }

    function initialiser(racine) {
        if (racine.matches && racine.matches('[data-vues]')) {
            preparer(racine);
        }
        racine.querySelectorAll('[data-vues]').forEach(preparer);
    }

    initialiser(document);

    // Contenu remplacé sans recharger la page (publique/js/zones.js)
    document.addEventListener('mrri:contenu', function (e) {
        (e.detail && e.detail.racines || []).forEach(initialiser);
    });
})();
