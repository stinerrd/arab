<?php
/**
 * Без JS форма отправляется целиком, результат — сообщением над следующим
 * вопросом. С JS (`app.js`, `[data-choice]`) проверка и следующий вопрос
 * идут через fetch, страница не перезагружается.
 *
 * Направление — по изучаемому языку ($lang): учит арабский — русское слово
 * и арабские варианты, учит русский — наоборот.
 *
 * @var array{token: string, prompt: string, prompt_lang: string, prompt_audio: ?string, translation_de: ?string, options: list<array{id: int, text: string}>, options_lang: string, score: array{right: int, total: int}}|null $question
 * @var int $minimum
 * @var string $lang
 */
use Arab\View;

$dir = static fn(string $l): string => $l === 'ar' ? 'rtl' : 'auto';
?>
<div class="page-head">
    <h1><?= View::t('Выбери перевод') ?></h1>
    <a href="/practice"><?= View::t('← Практика') ?></a>
</div>

<?php if ($question === null): ?>
    <p class="empty"><?= View::t('В словаре меньше {n} разных слов — не из чего выбирать.', ['n' => $minimum]) ?> <a href="/entries/new"><?= View::t('Добавить слово') ?></a></p>
<?php else: ?>
    <form class="choice" method="post" action="/practice/choice" data-choice>
        <?= View::csrf() ?>
        <input type="hidden" name="token" value="<?= View::e($question['token']) ?>" data-choice-token>

        <p class="choice-score muted" data-choice-score><?= $question['score']['total'] > 0 ? View::t('Верно {right} из {total}', $question['score']) : '' ?></p>

        <p class="choice-prompt">
            <span<?= $question['prompt_lang'] === 'ar' ? ' class="ar"' : '' ?> lang="<?= View::e($question['prompt_lang']) ?>" dir="<?= $dir($question['prompt_lang']) ?>" data-choice-prompt><?= View::e($question['prompt']) ?></span>
            <?php if ($question['prompt_lang'] === 'ar'): ?>
                <button type="button" class="speak" data-choice-prompt-speak data-lang="ar" data-speak="<?= View::e($question['prompt']) ?>"<?= $question['prompt_audio'] !== null ? ' data-audio="' . View::e($question['prompt_audio']) . '"' : '' ?> aria-label="<?= View::t('Озвучить') ?>" title="<?= View::t('Озвучить') ?>">🔊</button>
            <?php else: ?>
                <button type="button" class="speak" data-hint-speak data-hint-url="/practice/choice/hint" aria-label="<?= View::t('Послушать слово — подсказка') ?>" title="<?= View::t('Послушать слово (подсказка)') ?>">🔊</button>
            <?php endif; ?>
        </p>
        <p class="choice-prompt-de muted" data-choice-prompt-de lang="de"<?= $question['translation_de'] === null ? ' hidden' : '' ?>><?= View::e($question['translation_de'] ?? '') ?></p>

        <div class="choice-options" data-choice-options>
            <?php foreach ($question['options'] as $i => $option): ?>
                <button type="submit" class="choice-option" name="answer" value="<?= (int) $option['id'] ?>">
                    <span class="choice-key" aria-hidden="true"><?= $i + 1 ?></span>
                    <span class="<?= $question['options_lang'] === 'ar' ? 'ar' : 'choice-text' ?>" lang="<?= View::e($question['options_lang']) ?>" dir="<?= $dir($question['options_lang']) ?>"><?= View::e($option['text']) ?></span>
                    <span class="choice-translation" hidden></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="choice-result" data-choice-result role="status" aria-live="polite" hidden>
            <p class="choice-verdict" data-choice-verdict></p>
            <p>
                <a class="ar ar-inline" lang="ar" dir="rtl" data-choice-answer href="#"></a>
                <button type="button" class="speak" data-choice-speak data-lang="ar" aria-label="<?= View::t('Озвучить') ?>" title="<?= View::t('Озвучить') ?>">🔊</button>
                <span class="translit" data-choice-translit></span>
            </p>
            <button type="button" data-choice-next><?= View::t('Дальше →') ?></button>
        </div>
    </form>
<?php endif; ?>
