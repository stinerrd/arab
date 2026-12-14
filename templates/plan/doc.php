<?php
/**
 * Файл плана (plan/<name>.md), отрисованный Plan\Markdown.
 *
 * @var string $name
 * @var array<string, string> $docs
 * @var string $docTitle
 * @var string $html уже экранированный HTML
 */
use Arab\View;
?>
<p><a href="/plan">← <?= View::t('План') ?></a></p>
<nav class="plan-doc-nav">
    <?php foreach ($docs as $docName => $title): ?>
        <a href="/plan/<?= View::e($docName) ?>"<?= $docName === $name ? ' aria-current="page"' : '' ?> dir="auto"><?= View::e($title) ?></a>
    <?php endforeach; ?>
</nav>
<article class="plan-doc" lang="ru" dir="ltr">
<?= $html ?>
</article>
