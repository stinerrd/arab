<?php
/**
 * @var array<string, mixed> $entry
 * @var list<array<string, mixed>> $dialects
 * @var array<string, list<array<string, mixed>>> $recordings 'arabic' | 'plural' | 'variant:<id>' => записи
 * @var list<string> $sources
 * @var array<string, string> $ttsKeys "стиль|текст" => ключ кэша синтеза
 * @var array<string, string> $ttsFailed "стиль|текст" => не прошли самопроверку
 */
use Arab\ArabicText;
use Arab\Dictionary\Grammar;
use Arab\View;

$variantsByDialect = [];
foreach ($entry['variants'] as $variant) {
    $variantsByDialect[$variant['dialect_name']][] = $variant;
}

$firstRecording = static fn(string $key): ?int => isset($recordings[$key][0]) ? (int) $recordings[$key][0]['id'] : null;

$grammar = array_filter([
    $entry['part_of_speech'] !== null ? Grammar::PARTS_OF_SPEECH[$entry['part_of_speech']] ?? null : null,
    $entry['gender'] !== null ? Grammar::GENDERS[$entry['gender']] ?? null : null,
    $entry['kind'] === 'phrase' ? 'фраза' : null,
]);
?>
<article class="entry">
    <div class="entry-head">
        <p class="ar ar-big" lang="ar" dir="rtl"><?= View::e($entry['arabic']) ?></p>
        <?php View::partial('partials/speak', ['text' => $entry['arabic'], 'lang' => null, 'recording' => $firstRecording('arabic'), 'tts' => $ttsKeys['|' . $entry['arabic']] ?? null, 'ttsFailed' => isset($ttsFailed['|' . $entry['arabic']])]); ?>
    </div>

    <?php if ($firstRecording('arabic') === null && !isset($ttsKeys['|' . $entry['arabic']]) && isset($ttsFailed['|' . $entry['arabic']])): ?>
        <p class="hint">Синтез этого слова не прошёл самопроверку — 🔊 читает его голосом браузера.</p>
    <?php endif; ?>

    <?php if (!ArabicText::hasHarakat($entry['arabic'])): ?>
        <p class="hint hint-warn">Без огласовок: озвучка угадывает чтение и может ошибиться. <a href="/entries/<?= (int) $entry['id'] ?>/edit">Добавить огласовки</a></p>
    <?php endif; ?>

    <?php if ($entry['transliteration'] !== null): ?>
        <p class="translit"><?= View::e($entry['transliteration']) ?></p>
    <?php endif; ?>

    <p class="translation"><?= View::e($entry['translation_ru']) ?></p>
    <?php if ($entry['translation_de'] !== null): ?>
        <p class="translation translation-de" lang="de"><?= View::e($entry['translation_de']) ?></p>
    <?php endif; ?>

    <?php if ($grammar !== [] || $entry['root'] !== null || $entry['plural'] !== null): ?>
        <dl class="grammar">
            <?php if ($grammar !== []): ?>
                <dt>Грамматика</dt>
                <dd><?= View::e(implode(', ', $grammar)) ?></dd>
            <?php endif; ?>
            <?php if ($entry['root'] !== null): ?>
                <dt>Корень</dt>
                <dd>
                    <a class="ar-inline" lang="ar" dir="rtl" href="<?= View::e(View::url('/entries', ['root' => $entry['root']])) ?>" title="Все слова от этого корня"><?= View::e(implode(' ', mb_str_split($entry['root']))) ?></a>
                </dd>
            <?php endif; ?>
            <?php if ($entry['plural'] !== null): ?>
                <dt>Мн. число</dt>
                <dd>
                    <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($entry['plural']) ?></span>
                    <?php View::partial('partials/speak', ['text' => $entry['plural'], 'lang' => null, 'recording' => $firstRecording('plural'), 'tts' => $ttsKeys['|' . $entry['plural']] ?? null, 'ttsFailed' => isset($ttsFailed['|' . $entry['plural']])]); ?>
                </dd>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php View::partial('partials/category-chips', ['categories' => $entry['categories']]); ?>

    <?php if ($entry['note'] !== null): ?>
        <p class="note"><?= nl2br(View::e($entry['note'])) ?></p>
    <?php endif; ?>

    <div class="actions">
        <a class="button" href="/entries/<?= (int) $entry['id'] ?>/edit">Править</a>
        <form method="post" action="/entries/<?= (int) $entry['id'] ?>/delete" data-confirm="Удалить «<?= View::e($entry['arabic']) ?>» вместе с вариантами и историей повторений?">
            <?= View::csrf() ?>
            <button type="submit" class="button-danger">Удалить</button>
        </form>
    </div>
</article>

<?php View::partial('entries/recordings', ['entry' => $entry, 'recordings' => $recordings, 'sources' => $sources]); ?>

<section class="variants" id="variants">
    <h2>Диалекты</h2>

    <?php if ($variantsByDialect === []): ?>
        <p class="muted">Вариантов пока нет.</p>
    <?php endif; ?>

    <?php foreach ($variantsByDialect as $dialectName => $variants): ?>
        <h3><?= View::e($dialectName) ?></h3>
        <ul class="variant-list">
            <?php foreach ($variants as $variant): ?>
                <li>
                    <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($variant['arabic']) ?></span>
                    <?php View::partial('partials/speak', ['text' => $variant['arabic'], 'lang' => $variant['tts_lang'], 'recording' => $firstRecording('variant:' . (int) $variant['id']), 'tts' => $ttsKeys[$variant['dialect_code'] . '|' . $variant['arabic']] ?? null, 'ttsFailed' => isset($ttsFailed[$variant['dialect_code'] . '|' . $variant['arabic']])]); ?>
                    <?php if ($variant['transliteration'] !== null): ?>
                        <span class="translit"><?= View::e($variant['transliteration']) ?></span>
                    <?php endif; ?>
                    <?php if ($variant['note'] !== null): ?>
                        <span class="muted">— <?= View::e($variant['note']) ?></span>
                    <?php endif; ?>
                    <span class="row-actions">
                        <a href="/variants/<?= (int) $variant['id'] ?>/edit">изменить</a>
                        <form method="post" action="/variants/<?= (int) $variant['id'] ?>/delete" data-confirm="Удалить вариант «<?= View::e($variant['arabic']) ?>»?">
                            <?= View::csrf() ?>
                            <button type="submit" class="link-button">удалить</button>
                        </form>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>

    <details class="variant-add">
        <summary>Добавить вариант</summary>
        <?php View::partial('variants/fields', [
            'action' => '/entries/' . (int) $entry['id'] . '/variants',
            'variant' => null,
            'dialects' => $dialects,
            'submit' => 'Добавить',
        ]); ?>
    </details>
</section>
