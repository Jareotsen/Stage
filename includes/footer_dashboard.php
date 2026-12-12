<script src="../../publique/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../../publique/vendor/fonts/fonts.js"></script>
<script src="../../publique/js/confirmer.js?v=<?= (int) @filemtime(__DIR__ . '/../publique/js/confirmer.js') ?>"></script>
<script src="../../publique/js/vues.js?v=<?= (int) @filemtime(__DIR__ . '/../publique/js/vues.js') ?>"></script>
<script src="../../publique/js/squelettes.js?v=<?= (int) @filemtime(__DIR__ . '/../publique/js/squelettes.js') ?>"></script>
<script src="../../publique/js/zones.js?v=<?= (int) @filemtime(__DIR__ . '/../publique/js/zones.js') ?>"></script>
<script>
// Menu latéral sur téléphone : ouverture par le bouton, fermeture par le bouton,
// le fond sombre, la touche Échap ou le choix d'un lien
(function () {
    const bouton = document.querySelector('.mrri-menu-btn');
    const menu = document.getElementById('mrri-sidebar');
    const fond = document.querySelector('.mrri-sidebar-overlay');
    if (!bouton || !menu || !fond) {
        return;
    }

    function basculer(ouvrir) {
        menu.classList.toggle('show', ouvrir);
        fond.hidden = !ouvrir;
        document.body.classList.toggle('menu-ouvert', ouvrir);
        bouton.setAttribute('aria-expanded', ouvrir ? 'true' : 'false');
        bouton.setAttribute('aria-label', ouvrir ? 'Fermer le menu' : 'Ouvrir le menu');
    }

    bouton.addEventListener('click', function () {
        basculer(!menu.classList.contains('show'));
    });
    fond.addEventListener('click', function () {
        basculer(false);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && menu.classList.contains('show')) {
            basculer(false);
            bouton.focus();
        }
    });
    menu.querySelectorAll('a').forEach(function (lien) {
        lien.addEventListener('click', function () {
            basculer(false);
        });
    });
    // Retour sur grand écran : le menu redevient fixe, on retire l'état « ouvert »
    window.matchMedia('(min-width: 769px)').addEventListener('change', function (e) {
        if (e.matches) {
            basculer(false);
        }
    });
})();

// Formulaires en fenêtre modale : bouton [data-mrri-modal="id"] → <dialog id="id" class="mrri-modal">
// Fermeture : croix ou « Annuler » ([data-mrri-modal-close]), touche Échap, clic sur le fond.
// [data-ouvrir] sur le <dialog> (ex. erreur renvoyée par le serveur) ou l'ancre #id dans l'adresse l'ouvre au chargement.
(function () {
    const modales = document.querySelectorAll('dialog.mrri-modal');
    if (!modales.length || typeof HTMLDialogElement !== 'function') {
        return;
    }

    function ouvrir(modale) {
        if (!modale.open) {
            modale.showModal();
            document.body.classList.add('mrri-modal-ouverte');
        }
    }

    // Écoute globale : fonctionne aussi pour les boutons d'une zone remplacée sans rechargement
    document.querySelectorAll('[data-mrri-modal]').forEach(function (bouton) {
        bouton.setAttribute('aria-haspopup', 'dialog');
    });
    document.addEventListener('click', function (e) {
        const bouton = e.target.closest ? e.target.closest('[data-mrri-modal]') : null;
        const modale = bouton ? document.getElementById(bouton.getAttribute('data-mrri-modal')) : null;
        if (modale && modale.matches('dialog.mrri-modal')) {
            ouvrir(modale);
        }
    });

    modales.forEach(function (modale) {
        modale.addEventListener('close', function () {
            if (!document.querySelector('dialog.mrri-modal[open]')) {
                document.body.classList.remove('mrri-modal-ouverte');
            }
        });
        modale.querySelectorAll('[data-mrri-modal-close]').forEach(function (bouton) {
            bouton.addEventListener('click', function () {
                modale.close();
            });
        });
        // Clic sur le fond (en dehors de la boîte) : fermeture
        modale.addEventListener('mousedown', function (e) {
            if (e.target !== modale) {
                return;
            }
            const r = modale.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) {
                modale.close();
            }
        });
        // Ouverture directe depuis un lien : page.php#id-de-la-modale
        if (modale.hasAttribute('data-ouvrir') || window.location.hash === '#' + modale.id) {
            ouvrir(modale);
        }
    });
})();
</script>

</body>
</html>