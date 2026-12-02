<?php
/**
 * @var int $words записей в словаре
 * @var int $minimum сколько нужно для упражнения с выбором
 */
?>
<div class="page-head">
    <h1>Практика</h1>
</div>

<ul class="exercises">
    <li>
        <a class="exercise" href="/practice/choice">
            <strong>Выбери перевод</strong>
            <span class="muted">Слово по-русски — найди его среди пяти арабских.</span>
        </a>
        <?php if ($words < $minimum): ?>
            <p class="hint hint-warn">Нужно хотя бы <?= $minimum ?> разных слов в словаре, сейчас <?= $words ?>.</p>
        <?php endif; ?>
    </li>
    <li>
        <a class="exercise" href="/practice/typing">
            <strong>Напиши по-арабски</strong>
            <span class="muted">Слово по-русски — набери его на арабской клавиатуре. Ошибся — исправляй, пока не выйдет.</span>
        </a>
    </li>
</ul>
