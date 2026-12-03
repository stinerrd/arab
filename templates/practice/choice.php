<?php
/**
 * Без JS форма отправляется целиком, результат — сообщением над следующим
 * вопросом. С JS (`app.js`, `[data-choice]`) проверка и следующий вопрос
 * идут через fetch, страница не перезагружается.
 *
 * @var array{token: string, prompt: string, translation_de: ?string, options: list<array{id: int, arabic: string}>, score: array{right: int, total: int}}|null $question
 * @var int $minimum
 */
use Arab\View;
?>
<div class="page-head">
    <h1>Выбери перевод</h1>
    <a href="/practice">← Практика</a>
</div>

<?php if ($question === null): ?>
    <p class="empty">В словаре меньше <?= $minimum ?> разных слов — не из чего выбирать. <a href="/entries/new">Добавить слово</a></p>
<?php else: ?>
    <form class="choice" method="post" action="/practice/choice" data-choice>
        <?= View::csrf() ?>
        <input type="hidden" name="token" value="<?= View::e($question['token']) ?>" data-choice-token>

        <p class="choice-score muted" data-choice-score><?= $question['score']['total'] > 0 ? 'Верно ' . $question['score']['right'] . ' из ' . $question['score']['total'] : '' ?></p>

        <p class="choice-prompt">
            <span data-choice-prompt><?= View::e($question['prompt']) ?></span>
            <button type="button" class="speak" data-hint-speak data-hint-url="/practice/choice/hint" aria-label="Послушать слово — подсказка" title="Послушать слово (подсказка)">🔊</button>
        </p>
        <p class="choice-prompt-de muted" data-choice-prompt-de lang="de"<?= $question['translation_de'] === null ? ' hidden' : '' ?>><?= View::e($question['translation_de'] ?? '') ?></p>

        <div class="choice-options" data-choice-options>
            <?php foreach ($question['options'] as $i => $option): ?>
                <button type="submit" class="choice-option" name="answer" value="<?= (int) $option['id'] ?>">
                    <span class="choice-key" aria-hidden="true"><?= $i + 1 ?></span>
                    <span class="ar" lang="ar" dir="rtl"><?= View::e($option['arabic']) ?></span>
                    <span class="choice-translation" hidden></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="choice-result" data-choice-result role="status" aria-live="polite" hidden>
            <p class="choice-verdict" data-choice-verdict></p>
            <p>
                <a class="ar ar-inline" lang="ar" dir="rtl" data-choice-answer href="#"></a>
                <button type="button" class="speak" data-choice-speak data-lang="ar" aria-label="Озвучить" title="Озвучить">🔊</button>
                <span class="translit" data-choice-translit></span>
            </p>
            <button type="button" data-choice-next>Дальше →</button>
        </div>
    </form>
<?php endif; ?>
