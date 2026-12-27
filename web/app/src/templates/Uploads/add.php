<?php
$this->assign('title', 'Nouvelle numérisation');
?>
<h1>Découper un scan</h1>
<p>
    Types d'entrée acceptés, comme la classe Python <code>ScannerProcessor</code> :
    image <strong>JPG, PNG ou BMP</strong>, <strong>PDF</strong> multipage,
    <strong>TIFF</strong> multipage.
</p>
<?= $this->Form->create(null, ['type' => 'file']) ?>
<?= $this->Form->control('scan_file', [
    'type' => 'file',
    'label' => 'Scan (JPG, PNG, BMP, PDF ou TIFF)',
    'required' => true,
    'accept' => '.jpg,.jpeg,.png,.bmp,.pdf,.tif,.tiff',
]) ?>
<fieldset style="margin-top: 1.5rem; padding: 1rem; border: 1px solid #ddd; border-radius: 8px;">
    <legend style="padding: 0 0.5rem; font-weight: 600;">Mode de découpage</legend>
    <?= $this->Form->control('mode', [
        'type' => 'radio',
        'label' => false,
        'options' => [
            'multi' => ' Multi batch : toutes les photos détectées, par exemple plusieurs photos sur une même page scannée, PDF/TIFF page par page',
            'single' => ' Single : une seule photo, premier découpage détecté',
        ],
        'default' => 'multi',
    ]) ?>
    <p style="margin-top: 0.75rem;">
        Pour recadrer une photo à la main, utilisez l'interface CropperJS (mode single manuel).
        En cas d'erreur, le détail (type refusé, taille, réponse du service) s'affichera ici.
    </p>
</fieldset>
<?= $this->Form->button(__('Lancer le découpage'), ['style' => 'margin-top: 1rem; padding: 0.75rem 1.5rem; background: #667eea; color: white; border: none; border-radius: 25px; cursor: pointer; font-weight: 600;']) ?>
<?= $this->Form->end() ?>
