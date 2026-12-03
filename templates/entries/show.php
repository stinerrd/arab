<?php
/**
 * @var array<string, mixed> $entry
 * @var list<array<string, mixed>> $dialects
 * @var array<string, list<array<string, mixed>>> $recordings 'arabic' | 'plural' | 'translation' | 'variant:<id>' => записи
 * @var list<string> $sources
 * @var array<string, string> $ttsKeys TtsCache::ref() => ключ кэша синтеза
 * @var array<string, string> $ttsFailed TtsCache::ref() => не прошли самопроверку
 * @var string $studyLang ar | ru — у какого языка помечать «нет звука»
 */
use Arab\ArabicText;
use Arab\Audio\TtsCache;
use Arab\Dictionary\Grammar;
use Arab\I18n;
use Arab\View;

$variantsByDialect = [];
foreach ($entry['variants'] as $variant) {
    $variantsByDialect[$variant['dialect_name']][] = $variant;
}

$firstRecording = static function (string $key) use ($recordings): ?int {
    foreach ($recordings[$key] ?? [] as $recording) {
        if ((bool) $recording['has_audio']) {
            return (int) $recording['id'];
        }
    }

    return null;
};
$markAr = $studyLang === 'ar';
$ruRef = TtsCache::ref((string) $entry['translation_ru'], null, TtsCache::RU);

$grammar = array_filter([
    $entry['part_of_speech'] !== null ? I18n::t(Grammar::PARTS_OF_SPEECH[$entry['part_of_speech']] ?? '') : null,
    $entry['gender'] !== null ? I18n::t(Grammar::GENDERS[$entry['gender']] ?? '') : null,
    $entry['kind'] === 'phrase' ? I18n::t('фраза') : null,
]);
?>
<article class="entry">
    <div class="entry-head">
        <p class="ar ar-big" lang="ar" dir="rtl"><?= View::e($entry['arabic']) ?></p>
        <?php View::partial('partials/speak', ['text' => $entry['arabic'], 'lang' => null, 'recording' => $firstRecording('arabic'), 'tts' => $ttsKeys['|' . $entry['arabic']] ?? null, 'ttsFailed' => isset($ttsFailed['|' . $entry['arabic']]), 'markMissing' => $markAr]); ?>
    </div>

    <?php if ($markAr && $firstRecording('arabic') === null && !isset($ttsKeys['|' . $entry['arabic']]) && isset($ttsFailed['|' . $entry['arabic']])): ?>
        <p class="hint"><?= View::t('Синтез этого слова не прошёл самопроверку — 🔊 читает его голосом браузера.') ?></p>
    <?php endif; ?>

    <?php if (!ArabicText::hasHarakat($entry['arabic'])): ?>
        <p class="hint hint-warn"><?= View::t('Без огласовок: озвучка угадывает чтение и может ошибиться.') ?> <a href="/entries/<?= (int) $entry['id'] ?>/edit"><?= View::t('Добавить огласовки') ?></a></p>
    <?php endif; ?>

    <?php if ($entry['transliteration'] !== null): ?>
        <p class="translit"><?= View::e($entry['transliteration']) ?></p>
    <?php endif; ?>

    <p class="translation" dir="auto">
        <?= View::e($entry['translation_ru']) ?>
        <?php View::partial('partials/speak', ['text' => $entry['translation_ru'], 'lang' => 'ru', 'recording' => $firstRecording('translation'), 'tts' => $ttsKeys[$ruRef] ?? null, 'ttsFailed' => isset($ttsFailed[$ruRef]), 'markMissing' => !$markAr]); ?>
    </p>
    <?php if ($entry['transliteration_ru'] !== null): ?>
        <p class="translit" lang="ru-Latn" dir="ltr"><?= View::e($entry['transliteration_ru']) ?></p>
    <?php endif; ?>
    <?php if ($entry['translation_de'] !== null): ?>
        <p class="translation translation-de" lang="de"><?= View::e($entry['translation_de']) ?></p>
    <?php endif; ?>

    <?php if ($grammar !== [] || $entry['root'] !== null || $entry['plural'] !== null): ?>
        <dl class="grammar">
            <?php if ($grammar !== []): ?>
                <dt><?= View::t('Грамматика') ?></dt>
                <dd><?= View::e(implode(', ', $grammar)) ?></dd>
            <?php endif; ?>
            <?php if ($entry['root'] !== null): ?>
                <dt><?= View::t('Корень') ?></dt>
                <dd>
                    <a class="ar-inline" lang="ar" dir="rtl" href="<?= View::e(View::url('/entries', ['root' => $entry['root']])) ?>" title="<?= View::t('Все слова от этого корня') ?>"><?= View::e(implode(' ', mb_str_split($entry['root']))) ?></a>
                </dd>
            <?php endif; ?>
            <?php if ($entry['plural'] !== null): ?>
                <dt><?= View::t('Мн. число') ?></dt>
                <dd>
                    <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($entry['plural']) ?></span>
                    <?php View::partial('partials/speak', ['text' => $entry['plural'], 'lang' => null, 'recording' => $firstRecording('plural'), 'tts' => $ttsKeys['|' . $entry['plural']] ?? null, 'ttsFailed' => isset($ttsFailed['|' . $entry['plural']]), 'markMissing' => $markAr]); ?>
                </dd>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <?php View::partial('partials/category-chips', ['categories' => $entry['categories']]); ?>

    <?php if ($entry['note'] !== null): ?>
        <p class="note"><?= nl2br(View::e($entry['note'])) ?></p>
    <?php endif; ?>

    <div class="actions">
        <a class="button" href="/entries/<?= (int) $entry['id'] ?>/edit"><?= View::t('Править') ?></a>
        <form method="post" action="/entries/<?= (int) $entry['id'] ?>/delete" data-confirm="<?= View::t('Удалить «{w}» вместе с вариантами и историей повторений?', ['w' => $entry['arabic']]) ?>">
            <?= View::csrf() ?>
            <button type="submit" class="button-danger"><?= View::t('Удалить') ?></button>
        </form>
    </div>
</article>

<?php View::partial('entries/recordings', ['entry' => $entry, 'recordings' => $recordings, 'sources' => $sources]); ?>

<section class="variants" id="variants">
    <h2><?= View::t('Диалекты') ?></h2>

    <?php if ($variantsByDialect === []): ?>
        <p class="muted"><?= View::t('Вариантов пока нет.') ?></p>
    <?php endif; ?>

    <?php foreach ($variantsByDialect as $dialectName => $variants): ?>
        <h3><?= View::t($dialectName) ?></h3>
        <ul class="variant-list">
            <?php foreach ($variants as $variant): ?>
                <li>
                    <span class="ar-inline" lang="ar" dir="rtl"><?= View::e($variant['arabic']) ?></span>
                    <?php View::partial('partials/speak', ['text' => $variant['arabic'], 'lang' => $variant['tts_lang'], 'recording' => $firstRecording('variant:' . (int) $variant['id']), 'tts' => $ttsKeys[$variant['dialect_code'] . '|' . $variant['arabic']] ?? null, 'ttsFailed' => isset($ttsFailed[$variant['dialect_code'] . '|' . $variant['arabic']]), 'markMissing' => $markAr]); ?>
                    <?php if ($variant['transliteration'] !== null): ?>
                        <span class="translit"><?= View::e($variant['transliteration']) ?></span>
                    <?php endif; ?>
                    <?php if ($variant['note'] !== null): ?>
                        <span class="muted">— <?= View::e($variant['note']) ?></span>
                    <?php endif; ?>
                    <span class="row-actions">
                        <a href="/variants/<?= (int) $variant['id'] ?>/edit"><?= View::t('изменить') ?></a>
                        <form method="post" action="/variants/<?= (int) $variant['id'] ?>/delete" data-confirm="<?= View::t('Удалить вариант «{w}»?', ['w' => $variant['arabic']]) ?>">
                            <?= View::csrf() ?>
                            <button type="submit" class="link-button"><?= View::t('удалить') ?></button>
                        </form>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>

    <details class="variant-add">
        <summary><?= View::t('Добавить вариант') ?></summary>
        <?php View::partial('variants/fields', [
            'action' => '/entries/' . (int) $entry['id'] . '/variants',
            'variant' => null,
            'dialects' => $dialects,
            'submit' => I18n::t('Добавить'),
        ]); ?>
    </details>
</section>
