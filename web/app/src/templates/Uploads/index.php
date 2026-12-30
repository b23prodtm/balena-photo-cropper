<?php
$this->assign('title', 'Mes uploads');
?>
<h1>Mes uploads</h1>
<p>
    Historique de <strong>ce navigateur</strong> uniquement, conservé en
    stockage local si vous avez accepté la catégorie « Historique
    fonctionnel » dans « Gérer mes cookies ». Ce n’est pas un compte
    serveur : sans cet accord, aucun historique n’est conservé, et le
    retrait de l’accord le purge immédiatement.
</p>
<?php if (!empty($pendingHistory)): ?>
<script type="application/json" id="pendingHistory"><?= json_encode($pendingHistory, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
<div id="historyList"><p>Chargement de l’historique…</p></div>
<p style="margin-top: 1rem;">
    <?= $this->Html->link('Uploader un scan', ['action' => 'add'], ['class' => 'button']) ?>
</p>
