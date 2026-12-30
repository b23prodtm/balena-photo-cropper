<?php
$this->assign('title', 'Cropper');
?>

<?php $this->start('meta'); ?>
<meta name="csrf-token" content="<?= h($this->request->getAttribute('csrfToken')) ?>">
<?php $this->end(); ?>

<?php $this->start('css'); ?>
<link rel="stylesheet" href="/css/cropper.css?v=1.3.1">
<?php $this->end(); ?>

<div class="cropper-blocked" id="cropperBlocked">
    <p>Le cropper interactif charge la bibliothèque CropperJS depuis le CDN cdnjs.
    Elle est bloquée tant que la catégorie « Contenu externe » n'est pas acceptée :
    aucun appel à cdnjs n'a lieu avant votre accord. Le découpage single/multi batch
    reste disponible sans elle.</p>
    <p><a href="#" class="cookie-manage-link" data-cc="show-preferencesModal">Gérer mes cookies</a></p>
</div>

<div class="layout">
    <div class="header">
        <h1>Balena Photo Cropper</h1>
    </div>

    <div class="toolbar">
        <input type="file" id="fileInput" accept=".pdf,.tif,.tiff,.jpg,.jpeg">
        <button id="resetBtn">Reset</button>
        <button id="rotateBtn">Rotate</button>
        <button id="exportBtn">Export</button>
    </div>

    <div class="workspace">
        <div class="sidebar" id="pages"></div>
        <div class="canvas-panel">
            <img id="cropImage">
        </div>
    </div>
</div>

<?php
// Scripts bloqués en fin de contenu (pas dans le bloc 'script' du <head>) :
// le DOM du cropper existe déjà quand ils s'exécutent après accord, et la
// bibliothèque de consentement, chargée en fin de layout, les détecte.
?>
<script type="text/plain" data-category="external">
    // CropperJS CSS (cdnjs) : injectée seulement après accord, comme le JS.
    var cropperCss = document.createElement('link');
    cropperCss.rel = 'stylesheet';
    cropperCss.href = 'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css';
    document.head.appendChild(cropperCss);
    var blocked = document.getElementById('cropperBlocked');
    if (blocked) { blocked.remove(); }
</script>
<script type="text/plain" data-category="external" data-src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script type="text/plain" data-category="external" data-src="/js/app.js?v=1.3.1"></script>
