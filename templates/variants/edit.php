<?php
/**
 * @var array<string, mixed> $variant
 * @var list<array<string, mixed>> $dialects
 */
use Arab\I18n;
use Arab\View;
?>
<h1><?= View::t('Вариант для') ?> <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($variant['entry_arabic']) ?></span></h1>
<?php View::partial('variants/fields', [
    'action' => '/variants/' . (int) $variant['id'],
    'variant' => $variant,
    'dialects' => $dialects,
    'submit' => I18n::t('Сохранить'),
]); ?>
<p><a href="/entries/<?= (int) $variant['entry_id'] ?>#variants"><?= View::t('← к слову') ?></a></p>
