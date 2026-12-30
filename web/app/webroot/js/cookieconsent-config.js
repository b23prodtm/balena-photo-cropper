/**
 * CookieConsent v3.3.1 (vanilla-cookieconsent, MIT) — configuration du site.
 * Bibliothèque auto-hébergée : /vendor/cookieconsent-3.3.1/ (aucun CDN).
 *
 * Audit du code (main 3e877b9, 2026-12-28) :
 * - Aucun script d'analyse d'audience, aucune publicité, aucun réseau
 *   social, aucun iframe tiers, aucun document.cookie applicatif. Depuis l'issue #49, un
 *   historique d'uploads peut vivre en localStorage, uniquement
 *   après accord sur la catégorie « functional » (voir history.js) :
 *   rien avant choix ni en cas de refus, purge à la révocation.
 * - CSS et polices locales (Raleway auto-hébergée).
 * - Cookies strictement nécessaires : session PHP (messages flash,
 *   défauts CakePHP « php ») et jeton CSRF (httpOnly,
 *   CsrfProtectionMiddleware), plus le cookie de consentement
 *   « cc_cookie ».
 * - Seul contenu tiers : CropperJS 1.6.2 (CSS + JS) chargé depuis
 *   cdnjs (cdnjs.cloudflare.com) sur la page du cropper interactif
 *   (/cropper). Il est bloqué (type="text/plain"
 *   data-category="external") tant que la catégorie « external »
 *   n'est pas acceptée ; aucun appel à cdnjs n'a lieu avant l'accord.
 *   Le script local /js/app.js, qui dépend de CropperJS, est bloqué
 *   avec lui. Le reste du site (accueil, envoi single/multi batch)
 *   fonctionne sans cette catégorie.
 * - Les liens sortants (GitHub) ne chargent rien tant qu'ils ne sont
 *   pas cliqués : aucune catégorie pour eux.
 *
 * Le choix est conservé 182 jours (6 mois). Le lien permanent
 * « Gérer mes cookies » (data-cc="show-preferencesModal"), présent
 * dans le pied de page de toutes les pages (accueil, layout par
 * défaut, pages d'erreur), rouvre les préférences. Tout changement
 * de la catégorie « external » recharge la page : le retrait prend
 * ainsi effet immédiatement (un script déjà chargé ne peut pas être
 * déchargé sans rechargement), et l'acceptation active le cropper
 * interactif.
 */
(function (global) {
    'use strict';

    function initHistory() {
        if (global.PhotoCropperHistory) {
            global.PhotoCropperHistory.initPage();
        }
    }

    function reloadIfExternalChanged(changedCategories) {
        if (changedCategories && changedCategories.indexOf('external') !== -1 &&
                global.location && typeof global.location.reload === 'function') {
            global.location.reload();
        }
    }

    var config = {
        mode: 'opt-in',
        autoShow: true,
        manageScriptTags: true,
        cookie: {
            name: 'cc_cookie',
            path: '/',
            sameSite: 'Lax',
            expiresAfterDays: 182,
            // Secure uniquement en HTTPS : l'application peut aussi être
            // servie en HTTP sur le réseau local (balena, port 80), où un
            // cookie Secure ne serait jamais enregistré.
            secure: !!(global.location && global.location.protocol === 'https:')
        },
        guiOptions: {
            consentModal: {
                layout: 'cloud inline',
                position: 'bottom center',
                equalWeightButtons: true,
                flipButtons: false
            },
            preferencesModal: {
                layout: 'box',
                equalWeightButtons: true,
                flipButtons: false
            }
        },
        categories: {
            necessary: {
                enabled: true,
                readOnly: true
            },
            functional: {
                enabled: false,
                readOnly: false
            },
            external: {
                enabled: false,
                readOnly: false
            }
        },
        onFirstConsent: function () {
            initHistory();
        },
        onConsent: function () {
            initHistory();
        },
        onChange: function (param) {
            var changed = (param && param.changedCategories) || [];
            if (changed.indexOf('functional') !== -1 && global.PhotoCropperHistory) {
                if (global.PhotoCropperHistory.consentAccepted()) {
                    initHistory();
                } else {
                    // Révocation : purge immédiate, puis réaffichage.
                    global.PhotoCropperHistory.purge();
                    global.PhotoCropperHistory.render(
                        typeof document !== 'undefined' &&
                        document.getElementById('historyList'));
                }
            }
            reloadIfExternalChanged(changed);
        },
        language: {
            default: 'fr',
            translations: {
                fr: {
                    consentModal: {
                        title: 'Nous utilisons des cookies',
                        description: 'Nous utilisons des cookies strictement nécessaires au fonctionnement du site ' +
                            '(session et jeton de sécurité CSRF). ' +
                            'Avec votre accord, un historique de vos uploads peut être conservé dans ce navigateur (catégorie fonctionnelle), et la page du cropper interactif charge la bibliothèque CropperJS depuis le CDN cdnjs. ' +
                            'Aucun contenu tiers n\'est chargé avant votre choix. ' +
                            'Votre choix est conservé 6 mois et modifiable à tout moment via le lien « Gérer mes cookies ».',
                        acceptAllBtn: 'Tout accepter',
                        acceptNecessaryBtn: 'Tout refuser',
                        showPreferencesBtn: 'Personnaliser'
                    },
                    preferencesModal: {
                        title: 'Gérer mes cookies',
                        acceptAllBtn: 'Tout accepter',
                        acceptNecessaryBtn: 'Tout refuser',
                        savePreferencesBtn: 'Enregistrer mes choix',
                        closeIconLabel: 'Fermer',
                        sections: [
                            {
                                title: 'Vos choix',
                                description: 'Vous pouvez accepter, refuser ou personnaliser les contenus non essentiels. ' +
                                    'Le retrait de votre accord est possible à tout moment via le lien permanent « Gérer mes cookies » en bas de page, ' +
                                    'et prend effet immédiatement.'
                            },
                            {
                                title: 'Cookies strictement nécessaires',
                                description: 'Indispensables au fonctionnement du site, ils ne peuvent pas être désactivés : ' +
                                    'session, jeton de sécurité CSRF (httpOnly) et cookie mémorisant votre choix de consentement (6 mois). ' +
                                    'Aucun cookie d\'analyse d\'audience, de publicité ou de réseau social n\'est utilisé sur ce site.',
                                linkedCategory: 'necessary'
                            },
                            {
                                title: 'Historique fonctionnel (ce navigateur)',
                                description: 'Si vous acceptez, la liste de vos uploads est conservée dans le stockage local (localStorage) de ce navigateur, pour ne lister sur « Mes uploads » que vos propres fichiers. ' +
                                    'Ce n’est pas un compte serveur : rien n’est partagé entre navigateurs ou appareils. Sans votre accord, aucun historique n’est créé ni lu, et si vous retirez votre accord, l’historique est purgé immédiatement. ' +
                                    'Les fichiers déjà envoyés restent sur le serveur ; cette catégorie ne les supprime pas.',
                                linkedCategory: 'functional'
                            },
                            {
                                title: 'Contenu externe (CropperJS via cdnjs)',
                                description: 'Le cropper interactif utilise la bibliothèque CropperJS 1.6.2, chargée depuis le CDN cdnjs (cdnjs.cloudflare.com). ' +
                                    'Elle est bloquée tant que vous n\'avez pas accepté cette catégorie : aucun appel à cdnjs n\'a lieu avant votre accord, ' +
                                    'et le reste du site (accueil, découpage single/multi batch) fonctionne sans elle. ' +
                                    'Si vous retirez votre accord, CropperJS cesse d\'être chargé dès le rechargement de la page.',
                                linkedCategory: 'external'
                            }
                        ]
                    }
                }
            }
        }
    };

    global.PhotoCropperCookieConsent = {
        config: config,
        reloadIfExternalChanged: reloadIfExternalChanged
    };

    if (global.CookieConsent && typeof global.CookieConsent.run === 'function') {
        global.CookieConsent.run(config);
    }
})(typeof window !== 'undefined' ? window : globalThis);
