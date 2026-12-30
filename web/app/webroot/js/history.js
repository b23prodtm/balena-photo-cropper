/**
 * Historique photo par navigateur (issue #49).
 *
 * Ce n'est pas un compte serveur : les entrées vivent uniquement dans
 * le localStorage de ce navigateur, et seulement si la catégorie
 * CookieConsent « functional » a été acceptée. Avant choix ou en cas
 * de refus, rien n'est lu ni écrit ; à la révocation, l'historique
 * est purgé. Les fichiers eux-mêmes restent sur le serveur (anciens
 * scans publics non purgés par cette fonction).
 */
(function (global) {
    'use strict';

    var STORAGE_KEY = 'photo-cropper-history-v1';
    var CATEGORY = 'functional';
    var MAX_ENTRIES = 100;

    function storage() {
        try {
            return global.localStorage || null;
        } catch (e) {
            return null;
        }
    }

    function consentAccepted() {
        return !!(global.CookieConsent &&
            typeof global.CookieConsent.acceptedCategory === 'function' &&
            global.CookieConsent.acceptedCategory(CATEGORY));
    }

    function purge() {
        var store = storage();
        if (store) {
            try { store.removeItem(STORAGE_KEY); } catch (e) { /* ignore */ }
        }
    }

    // Refus explicite ou consentement expiré : aucun historique ne
    // doit subsister. Avant tout premier choix, on ne touche à rien
    // d'autre que cette purge de sécurité si un choix valide refuse.
    function enforceConsent() {
        var cc = global.CookieConsent;
        if (cc && typeof cc.validConsent === 'function' && cc.validConsent() &&
                !consentAccepted()) {
            purge();
            return false;
        }
        return consentAccepted();
    }

    function read() {
        if (!enforceConsent()) {
            return [];
        }
        var store = storage();
        if (!store) {
            return [];
        }
        try {
            var parsed = JSON.parse(store.getItem(STORAGE_KEY) || '[]');
            return Array.isArray(parsed) ? parsed.filter(function (entry) {
                return entry && typeof entry.url === 'string' &&
                    entry.url.indexOf('/uploads/') === 0;
            }) : [];
        } catch (e) {
            return [];
        }
    }

    function record(urls, source) {
        if (!consentAccepted() || !Array.isArray(urls)) {
            return false;
        }
        var store = storage();
        if (!store) {
            return false;
        }
        var entries = read();
        var seen = {};
        entries.forEach(function (entry) { seen[entry.url] = true; });
        var now = new Date().toISOString();
        var fresh = [];
        urls.forEach(function (url) {
            if (typeof url === 'string' && url.indexOf('/uploads/') === 0 && !seen[url]) {
                fresh.push({
                    url: url,
                    name: url.split('/').pop(),
                    source: source || 'upload',
                    date: now
                });
                seen[url] = true;
            }
        });
        entries = fresh.concat(entries);
        try {
            store.setItem(STORAGE_KEY, JSON.stringify(entries.slice(0, MAX_ENTRIES)));
            return true;
        } catch (e) {
            return false;
        }
    }

    function render(container, emptyMessage) {
        if (!container) {
            return;
        }
        container.innerHTML = '';
        if (!consentAccepted()) {
            enforceConsent();
            var refused = document.createElement('p');
            refused.textContent = 'Historique désactivé : acceptez la catégorie ' +
                '« Historique fonctionnel » dans « Gérer mes cookies » pour retrouver ' +
                'ici les uploads de ce navigateur. Sans cet accord, aucun historique ' +
                'n’est conservé.';
            container.appendChild(refused);
            return;
        }
        var entries = read();
        if (!entries.length) {
            var empty = document.createElement('p');
            empty.textContent = emptyMessage || 'Aucun upload dans l’historique de ce navigateur.';
            container.appendChild(empty);
            return;
        }
        var grid = document.createElement('div');
        grid.style.display = 'grid';
        grid.style.gridTemplateColumns = 'repeat(auto-fill, minmax(200px, 1fr))';
        grid.style.gap = '1rem';
        entries.forEach(function (entry) {
            var card = document.createElement('div');
            card.style.border = '1px solid #ddd';
            card.style.borderRadius = '8px';
            card.style.padding = '1rem';
            var link = document.createElement('a');
            link.href = entry.url;
            var img = document.createElement('img');
            img.src = entry.url;
            img.alt = entry.name || '';
            img.style.width = '100%';
            img.style.height = '150px';
            img.style.objectFit = 'cover';
            img.style.borderRadius = '4px';
            link.appendChild(img);
            var label = document.createElement('p');
            label.style.marginTop = '0.5rem';
            label.style.fontSize = '0.9rem';
            label.style.wordBreak = 'break-all';
            label.textContent = entry.name || entry.url;
            card.appendChild(link);
            card.appendChild(label);
            grid.appendChild(card);
        });
        container.appendChild(grid);
    }

    function initPage() {
        enforceConsent();
        var pending = document.getElementById('pendingHistory');
        if (pending) {
            try {
                var data = JSON.parse(pending.textContent || '{}');
                record(data.urls || [], data.source || 'upload');
            } catch (e) { /* pending data is best-effort only */ }
            pending.remove();
        }
        render(document.getElementById('historyList'));
    }

    global.PhotoCropperHistory = {
        STORAGE_KEY: STORAGE_KEY,
        CATEGORY: CATEGORY,
        consentAccepted: consentAccepted,
        enforceConsent: enforceConsent,
        purge: purge,
        read: read,
        record: record,
        render: render,
        initPage: initPage
    };

    // initPage is called by cookieconsent-config.js from onConsent /
    // onFirstConsent, once CookieConsent knows the visitor's choice:
    // recording before that would read consent as refused.
})(typeof window !== 'undefined' ? window : globalThis);
