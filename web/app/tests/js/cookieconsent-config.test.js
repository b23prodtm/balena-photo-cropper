'use strict';
/**
 * Tests de la configuration CookieConsent (sans navigateur).
 * Lancer : node --test web/app/tests/js/cookieconsent-config.test.js
 */
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function loadConfig(protocol) {
    const file = path.join(__dirname, '..', '..', 'webroot', 'js', 'cookieconsent-config.js');
    const code = fs.readFileSync(file, 'utf8');
    const sandbox = {
        console,
        location: { protocol: protocol || 'https:', reload() { sandbox.__reloaded = true; } }
    };
    sandbox.window = sandbox;
    sandbox.globalThis = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(code, sandbox);
    return sandbox;
}

test('categories: necessary locked, external off by default, no fictive category', () => {
    const { config } = loadConfig().PhotoCropperCookieConsent;
    assert.deepStrictEqual(Object.keys(config.categories).sort(), ['external', 'necessary']);
    assert.strictEqual(config.categories.necessary.enabled, true);
    assert.strictEqual(config.categories.necessary.readOnly, true);
    assert.strictEqual(config.categories.external.enabled, false);
    assert.strictEqual(config.mode, 'opt-in');
    assert.strictEqual(config.manageScriptTags, true);
});

test('choice kept 182 days, Secure only on HTTPS', () => {
    assert.strictEqual(loadConfig('https:').PhotoCropperCookieConsent.config.cookie.expiresAfterDays, 182);
    assert.strictEqual(loadConfig('https:').PhotoCropperCookieConsent.config.cookie.secure, true);
    assert.strictEqual(loadConfig('http:').PhotoCropperCookieConsent.config.cookie.secure, false);
});

test('french buttons at the same level', () => {
    const { config } = loadConfig().PhotoCropperCookieConsent;
    assert.strictEqual(config.guiOptions.consentModal.equalWeightButtons, true);
    const fr = config.language.translations.fr.consentModal;
    assert.strictEqual(fr.acceptNecessaryBtn, 'Tout refuser');
    assert.strictEqual(fr.showPreferencesBtn, 'Personnaliser');
    assert.strictEqual(fr.acceptAllBtn, 'Tout accepter');
});

test('withdrawal/acceptance of external reloads, necessary change does not', () => {
    const sandbox = loadConfig();
    const { reloadIfExternalChanged } = sandbox.PhotoCropperCookieConsent;
    reloadIfExternalChanged(['necessary']);
    assert.strictEqual(sandbox.__reloaded, undefined);
    reloadIfExternalChanged(['external']);
    assert.strictEqual(sandbox.__reloaded, true);
});
