<?php
/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     0.10.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 * @var \App\View\AppView $this
 */
$this->disableAutoLayout();
$this->assign('title', 'Accueil');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>
        <?= h($projectInfo['name']) ?> - CakePHP:
        <?= $this->fetch('title') ?>
    </title>
    <?= $this->Html->meta('icon') ?>

    <?= $this->Html->css(['normalize.min', 'milligram.min', 'fonts', 'cake', 'home']) ?>

    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
    <?= $this->fetch('script') ?>
    <link rel="stylesheet" href="/vendor/cookieconsent-3.3.1/cookieconsent.css?v=1.3.1">
    <link rel="stylesheet" href="/css/cookieconsent-site.css?v=1.3.1">
</head>
<body>
<style>
    .home-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 3rem 1rem;
        text-align: center;
        border-radius: 12px;
        margin-bottom: 2rem;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .home-header h1 { font-size: 2.5rem; margin-bottom: 0.5rem; font-weight: 700; }
    .home-header p { font-size: 1.1rem; opacity: 0.95; margin-bottom: 1rem; }
    .version {
        display: inline-block;
        background: rgba(255,255,255,0.2);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.9rem;
        margin-top: 0.5rem;
    }
    .status-badge {
        display: inline-block;
        padding: 0.4rem 0.8rem;
        background: #4caf50;
        color: white;
        border-radius: 20px;
        font-size: 0.85rem;
        font-weight: 600;
        margin-left: 0.5rem;
    }
    .nav-buttons {
        margin-top: 1.5rem;
        display: flex;
        gap: 1rem;
        justify-content: center;
        flex-wrap: wrap;
    }
    .nav-buttons a {
        display: inline-block;
        padding: 0.75rem 1.5rem;
        background: white;
        color: #667eea;
        text-decoration: none;
        border-radius: 25px;
        font-weight: 600;
        transition: transform 0.3s, box-shadow 0.3s;
        box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    }
    .nav-buttons a:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.2); }
    .nav-buttons a.primary { background: #667eea; color: white; }
    .nav-buttons a.primary:hover { background: #764ba2; }
    .ai-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 12px;
        padding: 2rem;
        box-shadow: 0 8px 16px rgba(102, 126, 234, 0.3);
        margin-bottom: 2rem;
    }
    .ai-card h2 { font-size: 1.8rem; margin-bottom: 1rem; text-align: center; }
    .ai-features {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
        margin: 1.5rem 0;
    }
    .ai-feature {
        background: rgba(255,255,255,0.15);
        padding: 1.2rem;
        border-radius: 8px;
        backdrop-filter: blur(10px);
    }
    .ai-feature h3 { font-size: 1.1rem; margin-bottom: 0.5rem; }
    .ai-feature p { font-size: 0.9rem; opacity: 0.95; margin: 0; }
    .ai-cta { text-align: center; margin-top: 1.5rem; }
    .ai-cta a {
        display: inline-block;
        padding: 1rem 2rem;
        background: white;
        color: #667eea;
        text-decoration: none;
        border-radius: 30px;
        font-weight: 700;
        font-size: 1.1rem;
        transition: transform 0.3s, box-shadow 0.3s;
        box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    }
    .ai-cta a:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.3); }
    .readme-toggle {
        background: white;
        border-radius: 8px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .readme-toggle summary {
        padding: 1.5rem 2rem;
        cursor: pointer;
        font-weight: 600;
        font-size: 1.2rem;
        color: #667eea;
        list-style: none;
        display: flex;
        justify-content: space-between;
        align-items: center;
        user-select: none;
    }
    .readme-toggle summary::-webkit-details-marker { display: none; }
    .readme-toggle summary::after { content: '▼'; transition: transform 0.3s; font-size: 0.8rem; }
    .readme-toggle[open] summary::after { transform: rotate(180deg); }
    .readme-toggle summary:hover { background: #f8f9fa; }
    .readme-toggle article { padding: 0 2rem 2rem; line-height: 1.8; }
    .readme-toggle article h1 {
        color: #667eea;
        font-size: 2rem;
        margin: 2rem 0 1rem;
        border-bottom: 3px solid #667eea;
        padding-bottom: 0.5rem;
    }
    .readme-toggle article h2 { color: #764ba2; font-size: 1.5rem; margin: 1.5rem 0 0.8rem; }
    .readme-toggle article code {
        background: #f4f4f4;
        padding: 0.2rem 0.4rem;
        border-radius: 3px;
        font-family: monospace;
        font-size: 0.9em;
        color: #d63384;
    }
    .readme-toggle article pre {
        background: #2d2d2d;
        color: #f8f8f2;
        padding: 1rem;
        border-radius: 5px;
        overflow-x: auto;
        margin: 1rem 0;
    }
    @media (max-width: 768px) {
        .home-header h1 { font-size: 1.8rem; }
        .nav-buttons { flex-direction: column; }
        .nav-buttons a { width: 100%; text-align: center; }
        .ai-features { grid-template-columns: 1fr; }
    }
</style>

<div class="home-header">
    <h1>🖼️ <?= $projectInfo['name']?></h1>
    <p><?= $projectInfo['description']?></p>
    <div class="version">
        Version <?= $projectInfo['version']?>
        <span class="status-badge">✓ Production Ready</span>
    </div>

    <div class="nav-buttons">
        <?= $this->Html->link('📷 Aller au Cropper', ['controller' => 'Uploads', 'action' => 'add'], ['class' => 'primary'])?>
        <?= $this->Html->link('📷 Interface CropperJS', ['controller' => 'Uploads', 'action' => 'cropper'], ['class' => 'primary'])?>
        <a href="https://github.com/b23prodtm/balena-photo-cropper" target="_blank">💻 GitHub</a>
    </div>
</div>

<div class="ai-card">
    <h2>✂️ Découpage de scans - single ou multi batch</h2>
    <div class="ai-features">
        <div class="ai-feature">
            <h3>🖼️ Single : une photo</h3>
            <p>Une image JPG, PNG ou BMP contenant une photo : premier découpage détecté, ou recadrage manuel dans l'interface CropperJS.</p>
        </div>
        <div class="ai-feature">
            <h3>🗂️ Multi batch : plusieurs photos par page</h3>
            <p>Un scan contenant plusieurs photos sur la même page est découpé en un fichier par photo détectée, dans l'ordre de lecture.</p>
        </div>
        <div class="ai-feature">
            <h3>📄 PDF et TIFF multipages</h3>
            <p>Chaque page d'un PDF ou d'un TIFF multipage est traitée comme un scan : toutes les photos de toutes les pages sont extraites.</p>
        </div>
        <div class="ai-feature">
            <h3>⚠️ Erreurs détaillées</h3>
            <p>Si un envoi échoue, le détail s'affiche : type de fichier refusé, taille limite, ou réponse du service de découpage.</p>
        </div>
    </div>
    <div class="ai-cta">
        <?= $this->Html->link('Découper un scan',
            ['controller' => 'Uploads', 'action' => 'add'])?>
    </div>
</div>

<section aria-label="Interface CropperJS">
    <h2>Interface CropperJS</h2>
    <p>Recadrage manuel d'une image dans le navigateur, avec export du crop.</p>
    <p><?= $this->Html->link('Ouvrir l’interface CropperJS', ['controller' => 'Uploads', 'action' => 'cropper']) ?></p>
</section>

<details class="readme-toggle">
    <summary>📖 Documentation complète du projet</summary>
    <article>
<?php if (!empty($readmeHtml)):?>
        <div class="readme">
            <?= $readmeHtml?>
        </div>
<?php endif;?>
    </article>
</details>
<footer><p><a href="#" class="cookie-manage-link" data-cc="show-preferencesModal">Gérer mes cookies</a></p></footer>
    <script src="/vendor/cookieconsent-3.3.1/cookieconsent.umd.js?v=1.3.1"></script>
    <script src="/js/history.js?v=1.3.1"></script>
    <script src="/js/cookieconsent-config.js?v=1.3.1"></script>
</body>
</html>
