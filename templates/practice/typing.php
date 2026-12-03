<?php
/**
 * Без JS — обычное поле (системная арабская клавиатура) и POST формы, разбор
 * ошибки рисует сервер. С JS (`app.js`, `[data-typing]`) — экранная
 * клавиатура стандартной арабской раскладки, проверка через fetch.
 *
 * @var array{token: string, prompt: string, translation_de: ?string, last: ?array{typed: string, letters: list<array{char: string, state: string}>}, score: array{right: int, total: int}}|null $question
 */
use Arab\View;

$last = $question['last'] ?? null;
?>
<div class="page-head">
    <h1><?= View::t('Напиши по-арабски') ?></h1>
    <a href="/practice"><?= View::t('← Практика') ?></a>
</div>

<?php if ($question === null): ?>
    <p class="empty"><?= View::t('В словаре нет слов — нечего набирать.') ?> <a href="/entries/new"><?= View::t('Добавить слово') ?></a></p>
<?php else: ?>
    <form class="typing" method="post" action="/practice/typing" data-typing autocomplete="off">
        <?= View::csrf() ?>
        <input type="hidden" name="token" value="<?= View::e($question['token']) ?>" data-typing-token>

        <p class="choice-score muted" data-typing-score><?= $question['score']['total'] > 0 ? View::t('С первой попытки {right} из {total}', $question['score']) : '' ?></p>

        <p class="choice-prompt">
            <span data-typing-prompt><?= View::e($question['prompt']) ?></span>
            <button type="button" class="speak" data-hint-speak data-hint-url="/practice/typing/hint" aria-label="<?= View::t('Послушать слово — подсказка') ?>" title="<?= View::t('Послушать слово (подсказка)') ?>">🔊</button>
        </p>
        <p class="ar ar-big hint-word" lang="ar" dir="rtl" data-hint-word hidden></p>
        <p class="choice-prompt-de muted" data-typing-prompt-de lang="de"<?= $question['translation_de'] === null ? ' hidden' : '' ?>><?= View::e($question['translation_de'] ?? '') ?></p>

        <div class="typing-check" data-typing-check<?= $last === null ? ' hidden' : '' ?>>
            <div class="letters" dir="rtl" lang="ar" data-typing-letters><?php if ($last !== null) { View::partial('practice/letters', ['letters' => $last['letters']]); } ?></div>
            <p class="hint"><?= View::t('Красное — не та буква, зачёркнутое — лишняя, пустая клетка — здесь не хватает буквы.') ?></p>
        </div>

        <input class="typing-input ar-input ar-input-big" type="text" name="typed" value="<?= View::e($last['typed'] ?? '') ?>" lang="ar" dir="rtl"
               autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" aria-label="<?= View::t('Слово по-арабски') ?>" data-typing-input>

        <div class="keyboard" dir="ltr" data-keyboard hidden></div>

        <div class="typing-actions" data-typing-actions>
            <button type="submit" name="check" value="1"><?= View::t('Проверить') ?></button>
            <button type="submit" name="give_up" value="1" class="button-secondary"><?= View::t('Сдаться') ?></button>
        </div>

        <div class="choice-result" data-typing-result role="status" aria-live="polite" hidden>
            <p class="choice-verdict" data-typing-verdict></p>
            <p>
                <a class="ar ar-inline" lang="ar" dir="rtl" data-typing-answer href="#"></a>
                <button type="button" class="speak" data-typing-speak data-lang="ar" aria-label="<?= View::t('Озвучить') ?>" title="<?= View::t('Озвучить') ?>">🔊</button>
                <span class="translit" data-typing-translit></span>
            </p>
            <button type="button" data-typing-next><?= View::t('Дальше →') ?></button>
        </div>
    </form>
<?php endif; ?>
