<?php
/**
 * Без JS — обычное поле (системная клавиатура) и POST формы, разбор ошибки
 * рисует сервер. С JS (`app.js`, `[data-typing]`) — экранная клавиатура
 * изучаемого языка ($lang: ar — Arabic 101, ru — ЙЦУКЕН), проверка через
 * fetch. Учит арабский — дано русское слово; учит русский — арабское.
 *
 * @var array{token: string, prompt: string, prompt_lang: string, prompt_audio: ?string, translation_de: ?string, last: ?array{typed: string, letters: list<array{char: string, state: string}>}, score: array{right: int, total: int}}|null $question
 * @var string $lang
 */
use Arab\View;

$last = $question['last'] ?? null;
$ar = $lang === 'ar';
?>
<div class="page-head">
    <h1><?= $ar ? View::t('Напиши по-арабски') : View::t('Напиши по-русски') ?></h1>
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
            <span<?= $ar ? '' : ' class="ar"' ?> lang="<?= View::e($question['prompt_lang']) ?>" dir="<?= $ar ? 'auto' : 'rtl' ?>" data-typing-prompt><?= View::e($question['prompt']) ?></span>
            <?php if ($ar): ?>
                <button type="button" class="speak" data-hint-speak data-hint-url="/practice/typing/hint" aria-label="<?= View::t('Послушать слово — подсказка') ?>" title="<?= View::t('Послушать слово (подсказка)') ?>">🔊</button>
            <?php else: ?>
                <button type="button" class="speak" data-typing-prompt-speak data-lang="ar" data-speak="<?= View::e($question['prompt']) ?>"<?= $question['prompt_audio'] !== null ? ' data-audio="' . View::e($question['prompt_audio']) . '"' : '' ?> aria-label="<?= View::t('Озвучить') ?>" title="<?= View::t('Озвучить') ?>">🔊</button>
                <span hidden data-hint-speak data-hint-url="/practice/typing/hint"></span>
            <?php endif; ?>
        </p>
        <p class="hint-word<?= $ar ? ' ar ar-big' : '' ?>" lang="<?= View::e($lang) ?>" dir="<?= $ar ? 'rtl' : 'auto' ?>" data-hint-word hidden></p>
        <p class="choice-prompt-de muted" data-typing-prompt-de lang="de"<?= $question['translation_de'] === null ? ' hidden' : '' ?>><?= View::e($question['translation_de'] ?? '') ?></p>

        <div class="typing-check" data-typing-check<?= $last === null ? ' hidden' : '' ?>>
            <div class="letters" dir="<?= $ar ? 'rtl' : 'ltr' ?>" lang="<?= View::e($lang) ?>" data-typing-letters><?php if ($last !== null) { View::partial('practice/letters', ['letters' => $last['letters']]); } ?></div>
            <p class="hint"><?= View::t('Красное — не та буква, зачёркнутое — лишняя, пустая клетка — здесь не хватает буквы.') ?></p>
        </div>

        <input class="typing-input<?= $ar ? ' ar-input ar-input-big' : ' ru-input-big' ?>" type="text" name="typed" value="<?= View::e($last['typed'] ?? '') ?>" lang="<?= View::e($lang) ?>" dir="<?= $ar ? 'rtl' : 'ltr' ?>"
               autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" aria-label="<?= $ar ? View::t('Слово по-арабски') : View::t('Слово по-русски') ?>" data-typing-input>

        <div class="keyboard" dir="ltr" data-keyboard="<?= View::e($lang) ?>" hidden></div>

        <div class="typing-actions" data-typing-actions>
            <button type="submit" name="check" value="1"><?= View::t('Проверить') ?></button>
            <button type="submit" name="give_up" value="1" class="button-secondary"><?= View::t('Сдаться') ?></button>
        </div>

        <div class="choice-result" data-typing-result role="status" aria-live="polite" hidden>
            <p class="choice-verdict" data-typing-verdict></p>
            <p>
                <a class="ar-inline<?= $ar ? ' ar' : '' ?>" lang="<?= View::e($lang) ?>" data-typing-answer href="#"></a>
                <button type="button" class="speak" data-typing-speak data-lang="ar" aria-label="<?= View::t('Озвучить') ?>" title="<?= View::t('Озвучить') ?>">🔊</button>
                <span class="translit" data-typing-translit></span>
            </p>
            <button type="button" data-typing-next><?= View::t('Дальше →') ?></button>
        </div>
    </form>
<?php endif; ?>
