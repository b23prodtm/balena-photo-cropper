<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use Cake\TestSuite\TestCase;

/**
 * CookieConsent v3.3.1 auto-hébergé : vérifications statiques du
 * premier affichage (boutons français au même niveau), du refus, de la
 * personnalisation, de la réouverture (« Gérer mes cookies »), du
 * blocage de CropperJS (cdnjs) avant accord et du retrait effectif.
 */
class CookieConsentTest extends TestCase
{
    private string $appDir;
    private string $rootDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->appDir = dirname(__DIR__, 3);
        $this->rootDir = dirname($this->appDir, 2);
    }

    private function read(string $path): string
    {
        $this->assertFileExists($path);

        return (string)file_get_contents($path);
    }

    public function testVendoredAssetsPinnedAndLicensed(): void
    {
        $vendor = $this->appDir . '/webroot/vendor/cookieconsent-3.3.1';
        $this->assertFileExists($vendor . '/cookieconsent.umd.js');
        $this->assertFileExists($vendor . '/cookieconsent.css');
        $umd = $this->read($vendor . '/cookieconsent.umd.js');
        $this->assertStringContainsString('CookieConsent 3.3.1', $umd);
        $license = $this->read($vendor . '/LICENSE');
        $this->assertStringContainsString('MIT License', $license);
        $this->assertStringContainsString('Orest Bida', $license);
    }

    public function testConfigFrenchEqualButtonsSixMonths(): void
    {
        $config = $this->read($this->appDir . '/webroot/js/cookieconsent-config.js');
        // Choix conservé 182 jours, mode opt-in (rien avant accord).
        $this->assertStringContainsString('expiresAfterDays: 182', $config);
        $this->assertStringContainsString("mode: 'opt-in'", $config);
        $this->assertStringContainsString('manageScriptTags: true', $config);
        // Boutons au même niveau, en français.
        $this->assertStringContainsString('equalWeightButtons: true', $config);
        $this->assertStringContainsString("'Tout refuser'", $config);
        $this->assertStringContainsString("'Personnaliser'", $config);
        $this->assertStringContainsString("'Tout accepter'", $config);
        // Catégories fondées sur l'audit : nécessaires verrouillés,
        // contenu externe (CropperJS/cdnjs) désactivé par défaut,
        // aucune catégorie d'audience/publicité/réseaux sociaux.
        $this->assertStringContainsString('necessary:', $config);
        $this->assertStringContainsString('readOnly: true', $config);
        $this->assertStringContainsString('external:', $config);
        $this->assertStringNotContainsString('analytics:', $config);
        $this->assertStringNotContainsString('publicite:', $config);
        // Retrait effectif : rechargement au changement de catégorie.
        $this->assertStringContainsString('onChange', $config);
        $this->assertStringContainsString('reloadIfExternalChanged', $config);
        // Aucun CDN pour la bibliothèque elle-même (cdnjs n'est cité
        // qu'en texte, pour décrire CropperJS).
        $this->assertStringNotContainsString('https://cdnjs', $config);
        $this->assertStringNotContainsString('https://cdn', $config);
    }

    public function testButtonOrderCss(): void
    {
        $css = $this->read($this->appDir . '/webroot/css/cookieconsent-site.css');
        $this->assertStringContainsString('[data-role="necessary"]', $css);
        $this->assertStringContainsString('[data-role="show"]', $css);
        $this->assertStringContainsString('[data-role="all"]', $css);
        // Ordre Tout refuser (1), Personnaliser (2), Tout accepter (3).
        $this->assertLessThan(
            strpos($css, '[data-role="show"]'),
            strpos($css, '[data-role="necessary"]')
        );
        $this->assertLessThan(
            strpos($css, '[data-role="all"]'),
            strpos($css, '[data-role="show"]')
        );
    }

    /**
     * @dataProvider layoutProvider
     */
    public function testPagesLoadLocalAssetsAndManageLink(string $relative): void
    {
        $page = $this->read($this->appDir . '/' . $relative);
        $this->assertStringContainsString('/vendor/cookieconsent-3.3.1/cookieconsent.css', $page);
        $this->assertStringContainsString('/vendor/cookieconsent-3.3.1/cookieconsent.umd.js', $page);
        $this->assertStringContainsString('/js/cookieconsent-config.js', $page);
        $this->assertStringContainsString('/css/cookieconsent-site.css', $page);
        // Lien permanent de réouverture des préférences.
        $this->assertStringContainsString('data-cc="show-preferencesModal"', $page);
        $this->assertStringContainsString('Gérer mes cookies', $page);
        // Aucun CDN dans les pages elles-mêmes.
        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $page);
        $this->assertStringNotContainsString('https://cdn', $page);
        // La bibliothèque est chargée après le contenu (scripts bloqués
        // éventuels déjà présents dans le DOM).
        $this->assertLessThan(
            strpos($page, 'cookieconsent.umd.js'),
            strpos($page, "fetch('content')") !== false
                ? strpos($page, "fetch('content')")
                : strpos($page, 'readme-toggle')
        );
    }

    public static function layoutProvider(): array
    {
        return [
            'default layout' => ['src/templates/layout/default.php'],
            'error layout' => ['src/templates/layout/error.php'],
            'standalone home' => ['src/templates/Pages/home.php'],
        ];
    }

    public function testCropperBlockedBeforeConsent(): void
    {
        $cropper = $this->read($this->appDir . '/src/templates/Uploads/cropper.php');
        // CropperJS n'est référencé qu'en scripts bloqués, jamais en
        // src/href directement chargeable avant accord.
        $this->assertStringContainsString(
            '<script type="text/plain" data-category="external" '
            . 'data-src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>',
            $cropper
        );
        $this->assertStringContainsString(
            '<script type="text/plain" data-category="external" data-src="/js/app.js"></script>',
            $cropper
        );
        $this->assertStringContainsString('<script type="text/plain" data-category="external">', $cropper);
        $this->assertStringNotContainsString('<script src="https://cdnjs', $cropper);
        $this->assertStringNotContainsString(
            '<link rel="stylesheet" href="https://cdnjs',
            $cropper
        );
        // Assets locaux servis depuis webroot (pas de préfixe /assets
        // sans correspondance nginx/webroot).
        $this->assertStringContainsString('/css/cropper.css', $cropper);
        $this->assertStringNotContainsString('/assets/', $cropper);
        // Message explicatif + réouverture tant que le cropper est bloqué.
        $this->assertStringContainsString('cropperBlocked', $cropper);
        $this->assertStringContainsString('Gérer mes cookies', $cropper);
        // Scripts bloqués après le DOM du cropper, pas dans le <head>.
        $this->assertLessThan(
            strpos($cropper, 'data-category="external"'),
            strpos($cropper, 'id="cropImage"')
        );
    }

    public function testReadmeDocumentsCookies(): void
    {
        $readme = $this->read($this->rootDir . '/README.md');
        $this->assertStringContainsString('CookieConsent', $readme);
        $this->assertStringContainsString('3.3.1', $readme);
        $this->assertStringContainsString('cookieconsent-3.3.1', $readme);
        $this->assertStringContainsString('Gérer mes cookies', $readme);
        $this->assertStringContainsString('182 days', $readme);
    }
}
