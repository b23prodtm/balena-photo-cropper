'use strict';
/* Consent tests for the per-browser upload history (issue #49). */
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

function loadHistory(consent) {
    const store = new Map();
    const sandbox = {
        console,
        localStorage: {
            getItem: (k) => (store.has(k) ? store.get(k) : null),
            setItem: (k, v) => store.set(k, String(v)),
            removeItem: (k) => store.delete(k),
        },
        CookieConsent: {
            acceptedCategory: (c) => c === 'functional' && consent.accepted,
            validConsent: () => consent.valid,
        },
    };
    sandbox.window = sandbox;
    sandbox.globalThis = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(fs.readFileSync(
        __dirname + '/../web/app/webroot/js/history.js', 'utf8'), sandbox);
    return { history: sandbox.PhotoCropperHistory, store };
}

// Before any choice: nothing recorded, nothing read.
let consent = { accepted: false, valid: false };
let env = loadHistory(consent);
assert.strictEqual(env.history.record(['/uploads/a.jpg'], 'multi'), false);
assert.strictEqual(env.history.read().length, 0);
assert.strictEqual(env.store.size, 0, 'no localStorage write before choice');

// Explicit refusal: still nothing, and a stale history is purged.
consent = { accepted: false, valid: true };
env = loadHistory(consent);
env.store.set(env.history.STORAGE_KEY, JSON.stringify([{ url: '/uploads/old.jpg' }]));
assert.strictEqual(env.history.record(['/uploads/a.jpg'], 'multi'), false);
assert.strictEqual(env.history.read().length, 0);
assert.strictEqual(env.store.has(env.history.STORAGE_KEY), false, 'refusal purges stale history');

// Functional consent accepted: only own uploads recorded, deduped.
consent = { accepted: true, valid: true };
env = loadHistory(consent);
assert.strictEqual(env.history.record(['/uploads/a.jpg', '/uploads/b.jpg'], 'multi'), true);
assert.strictEqual(env.history.record(['/uploads/a.jpg'], 'single'), true);
assert.strictEqual(env.history.record(['https://example.test/x.jpg', '/etc/passwd'], 'multi'), true);
const entries = env.history.read();
assert.strictEqual(JSON.stringify(entries.map((e) => e.url)), JSON.stringify(['/uploads/a.jpg', '/uploads/b.jpg']));

// Revocation: purge removes everything immediately.
consent.accepted = false;
env.history.purge();
assert.strictEqual(env.store.has(env.history.STORAGE_KEY), false);
assert.strictEqual(env.history.read().length, 0);

// CookieConsent config exposes the functional category, off by default,
// with a preferences section and purge on change.
const configSandbox = { console, location: { protocol: 'https:' } };
configSandbox.window = configSandbox;
configSandbox.globalThis = configSandbox;
vm.createContext(configSandbox);
vm.runInContext(fs.readFileSync(
    __dirname + '/../web/app/webroot/js/cookieconsent-config.js', 'utf8'), configSandbox);
const config = configSandbox.PhotoCropperCookieConsent.config;
assert.strictEqual(config.categories.functional.enabled, false);
assert.strictEqual(config.categories.functional.readOnly, false);
const sections = config.language.translations.fr.preferencesModal.sections;
assert.ok(sections.some((s) => s.linkedCategory === 'functional'),
    'functional category documented in preferences');

console.log('history consent tests: OK');
