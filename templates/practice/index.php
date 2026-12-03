<?php
/**
 * @var int $words записей в словаре
 * @var int $minimum сколько нужно для упражнения с выбором
 * @var string $lang изучаемый язык
 */
use Arab\View;

$ar = $lang === 'ar';
?>
<div class="page-head">
    <h1><?= View::t('Практика') ?></h1>
</div>

<ul class="exercises">
    <li>
        <a class="exercise" href="/practice/choice">
            <strong><?= View::t('Выбери перевод') ?></strong>
            <span class="muted"><?= $ar ? View::t('Слово по-русски — найди его среди пяти арабских.') : View::t('Слово по-арабски — найди его среди пяти русских.') ?></span>
        </a>
        <?php if ($words < $minimum): ?>
            <p class="hint hint-warn"><?= View::t('Нужно хотя бы {min} разных слов в словаре, сейчас {n}.', ['min' => $minimum, 'n' => $words]) ?></p>
        <?php endif; ?>
    </li>
    <li>
        <a class="exercise" href="/practice/typing">
            <strong><?= $ar ? View::t('Напиши по-арабски') : View::t('Напиши по-русски') ?></strong>
            <span class="muted"><?= $ar ? View::t('Слово по-русски — набери его на арабской клавиатуре. Ошибся — исправляй, пока не выйдет.') : View::t('Слово по-арабски — набери его на русской клавиатуре. Ошибся — исправляй, пока не выйдет.') ?></span>
        </a>
    </li>
</ul>
