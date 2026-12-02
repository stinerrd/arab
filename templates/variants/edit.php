<?php
/**
 * @var array<string, mixed> $variant
 * @var list<array<string, mixed>> $dialects
 */
use Arab\View;
?>
<h1>Вариант для <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($variant['entry_arabic']) ?></span></h1>
<?php View::partial('variants/fields', [
    'action' => '/variants/' . (int) $variant['id'],
    'variant' => $variant,
    'dialects' => $dialects,
    'submit' => 'Сохранить',
]); ?>
<p><a href="/entries/<?= (int) $variant['entry_id'] ?>#variants">← к слову</a></p>
