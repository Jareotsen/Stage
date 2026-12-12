/*
 * Recherches, filtres, tris et pagination sans recharger toute la page.
 *
 * Une page marque les parties qui dépendent de la recherche avec data-zone="nom"
 * (ex. data-zone="resultats", data-zone="filtres"). Ensuite, automatiquement :
 *   - un formulaire GET qui vise la même page (recherche, filtres, tri) ;
 *   - un lien vers la même page situé dans une zone (pagination, « × » d'un filtre,
 *     catégorie…) ou portant data-zone-lien ;
 * chargent la nouvelle version de la page en arrière-plan et ne remplacent que les
 * zones. L'adresse est mise à jour (précédent / suivant fonctionnent) et le champ
 * en cours de saisie garde le focus.
 *
 * À exclure : data-sans-zone sur le formulaire ou le lien. Sans JavaScript, tout
 * fonctionne comme avant (rechargement classique).
 */
(function () {
    'use strict';

    if (!window.fetch || !window.DOMParser || !window.history.pushState || !document.querySelector('[data-zone]')) {
        return;
    }

    var html = document.documentElement;
    var chemin = window.location.pathname;
    var requeteEnCours = null;
    var reduit = window.matchMedia('(prefers-reduced-motion: reduce)');

    // Annonce pour les lecteurs d'écran
    var annonce = document.createElement('div');
    annonce.className = 'visually-hidden';
    annonce.setAttribute('aria-live', 'polite');
    document.body.appendChild(annonce);

    function memePage(url) {
        return url.origin === window.location.origin && url.pathname === chemin;
    }

    function echapperSelecteur(valeur) {
        return window.CSS && CSS.escape ? CSS.escape(valeur) : valeur.replace(/"/g, '\\"');
    }

    function debutChargement() {
        html.classList.add('zone-en-cours');
        document.querySelectorAll('[data-zone]').forEach(function (zone) {
            zone.setAttribute('aria-busy', 'true');
            // La zone qui contient le champ en cours de saisie reste nette
            if (!zone.contains(document.activeElement)) {
                zone.classList.add('zone-chargement');
            }
        });
    }

    function finChargement() {
        html.classList.remove('zone-en-cours');
        document.querySelectorAll('[data-zone]').forEach(function (zone) {
            zone.removeAttribute('aria-busy');
            zone.classList.remove('zone-chargement');
        });
    }

    function remplacerZones(doc) {
        var actif = document.activeElement;
        var idActif = actif && actif.id ? actif.id : null;
        var selection = null;
        try {
            if (idActif && typeof actif.selectionStart === 'number') {
                selection = [actif.selectionStart, actif.selectionEnd];
            }
        } catch (e) { /* champ sans sélection (date, select…) */ }

        var nouvelles = [];
        document.querySelectorAll('[data-zone]').forEach(function (zone) {
            var nom = zone.getAttribute('data-zone');
            var remplacante = doc.querySelector('[data-zone="' + echapperSelecteur(nom) + '"]');
            if (remplacante) {
                var copie = document.importNode(remplacante, true);
                zone.replaceWith(copie);
                nouvelles.push(copie);
            }
        });

        if (doc.title) {
            document.title = doc.title;
        }

        if (idActif) {
            var champ = document.getElementById(idActif);
            if (champ && champ !== document.activeElement) {
                champ.focus({ preventScroll: true });
                if (selection && champ.setSelectionRange) {
                    try { champ.setSelectionRange(selection[0], selection[1]); } catch (e) { /* ignoré */ }
                }
            }
        }

        // Les autres scripts (affichage Grille/Tableau, images…) s'appliquent au nouveau contenu
        document.dispatchEvent(new CustomEvent('mrri:contenu', { detail: { racines: nouvelles } }));
    }

    function charger(url, ajouterHistorique, defiler) {
        if (requeteEnCours) {
            requeteEnCours.abort();
        }
        var controleur = new AbortController();
        requeteEnCours = controleur;
        debutChargement();

        fetch(url, {
            signal: controleur.signal,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'fetch' }
        })
            .then(function (reponse) {
                // Redirection vers une autre page (session expirée…) : navigation normale
                if (!reponse.ok || !memePage(new URL(reponse.url))) {
                    throw new Error('navigation');
                }
                return reponse.text();
            })
            .then(function (texte) {
                var doc = new DOMParser().parseFromString(texte, 'text/html');

                if (ajouterHistorique) {
                    window.history.pushState({ mrriZone: true }, '', url);
                }

                if (document.startViewTransition && !reduit.matches) {
                    html.classList.add('mrri-vt-vue');
                    var transition = document.startViewTransition(function () { remplacerZones(doc); });
                    transition.finished.then(fin, fin);
                } else {
                    remplacerZones(doc);
                }

                function fin() {
                    html.classList.remove('mrri-vt-vue');
                }

                // Haut des résultats hors de l'écran : on y remonte en douceur
                var resultats = document.querySelector('[data-zone="resultats"]');
                if (defiler && resultats && resultats.getBoundingClientRect().top < 0) {
                    resultats.scrollIntoView({ behavior: reduit.matches ? 'auto' : 'smooth', block: 'start' });
                }

                annonce.textContent = '';
                window.setTimeout(function () { annonce.textContent = 'Résultats mis à jour.'; }, 50);
            })
            .catch(function (erreur) {
                if (erreur && erreur.name === 'AbortError') {
                    return;
                }
                window.location.href = url; // en cas de problème : rechargement classique
            })
            .then(function () {
                if (requeteEnCours === controleur) {
                    requeteEnCours = null;
                    finChargement();
                }
            });
    }

    // Formulaires GET vers la même page : recherche, filtres, tri
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || form.hasAttribute('data-sans-zone')) {
            return;
        }
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') {
            return;
        }
        var cible = form.getAttribute('target');
        if (cible && cible !== '_self') {
            return;
        }
        var url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        if (!memePage(url)) {
            return;
        }
        e.preventDefault();

        var parametres = new URLSearchParams();
        new FormData(form, e.submitter || undefined).forEach(function (valeur, cle) {
            if (typeof valeur === 'string' && valeur !== '') {
                parametres.append(cle, valeur);
            }
        });
        url.search = parametres.toString();
        url.hash = '';
        charger(url.href, true, true);
    });

    // Liens vers la même page dans une zone : pagination, filtres, « × »
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }
        var lien = e.target.closest ? e.target.closest('a[href]') : null;
        if (!lien || (!lien.closest('[data-zone]') && !lien.hasAttribute('data-zone-lien'))) {
            return;
        }
        if ((lien.target && lien.target !== '_self') || lien.hasAttribute('download') || lien.hasAttribute('data-sans-zone')) {
            return;
        }
        var url = new URL(lien.href, window.location.href);
        if (!memePage(url) || url.searchParams.has('export')) {
            return;
        }
        if (url.search === window.location.search && url.hash !== '') {
            return; // simple ancre dans la page
        }
        e.preventDefault();
        if (lien.classList.contains('desactive')) {
            return;
        }
        charger(url.href, true, true);
    });

    // Précédent / suivant
    window.history.replaceState({ mrriZone: true }, '', window.location.href);
    window.addEventListener('popstate', function (e) {
        if (e.state && e.state.mrriZone) {
            charger(window.location.href, false, false);
        }
    });
})();
