<?php
$cakeDescription = 'Balena Photo Cropper';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $cakeDescription ?>: <?= $this->fetch('title') ?></title>
    <?= $this->Html->meta('icon') ?>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
    <?= $this->fetch('script') ?>
    <link rel="stylesheet" href="/vendor/cookieconsent-3.3.1/cookieconsent.css?v=1.3.1">
    <link rel="stylesheet" href="/css/cookieconsent-site.css?v=1.3.1">
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.6;
            color: #333;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            margin: 0;
        }
        .main-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .main-header nav {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .main-header a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            transition: background 0.3s;
        }
        .main-header a:hover { background: rgba(255,255,255,0.2); }
        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
            flex: 1;
            width: 100%;
        }
        .flash-message {
            padding: 1rem;
            margin-bottom: 1rem;
            border-radius: 4px;
        }
        .flash-message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .flash-message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .main-footer {
            text-align: center;
            padding: 2rem;
            background: #2d2d2d;
            color: #999;
            margin-top: auto;
        }
    </style>
</head>
<body>
    <header class="main-header">
        <nav>
            <div>
                <?= $this->Html->link('🖼️ Photo Cropper', '/', ['style' => 'font-size: 1.3rem; font-weight: 700;']) ?>
            </div>
            <div>
                <?= $this->Html->link('Accueil', '/') ?>
                <?= $this->Html->link('Cropper', ['controller' => 'Uploads', 'action' => 'add']) ?>
                <a href="https://github.com/b23prodtm/balena-photo-cropper" target="_blank">GitHub</a>
            </div>
        </nav>
    </header>

    <div class="container">
        <?= $this->Flash->render() ?>
        <?= $this->fetch('content') ?>
    </div>

    <footer class="main-footer">
        <p>🐳 Docker Compose | ⚡ CakePHP & OpenCV | 🔧 Bruno (b23prodtm)</p>
        <p style="margin-top: 0.5rem; font-size: 0.9rem;">© 2026 Photo Cropper</p>
        <p style="margin-top: 0.5rem; font-size: 0.9rem;"><a href="#" class="cookie-manage-link" data-cc="show-preferencesModal">Gérer mes cookies</a></p>
    </footer>
    <script src="/vendor/cookieconsent-3.3.1/cookieconsent.umd.js?v=1.3.1"></script>
    <script src="/js/history.js?v=1.3.1"></script>
    <script src="/js/cookieconsent-config.js?v=1.3.1"></script>
</body>
</html>