<?php
/**
 * @var Arab\Dictionary\EntryFilter $filter
 * @var list<array<string, mixed>> $entries
 * @var int $total
 * @var list<array<string, mixed>> $categories
 * @var array<string, mixed>|null $activeCategory
 * @var array<int, int> $recordingIds entry_id => id записи носителя (арабское слово)
 * @var array<int, int> $ruRecordingIds entry_id => id записи русского перевода
 * @var array<string, string> $ttsKeys TtsCache::ref() => ключ кэша синтеза
 * @var array<string, string> $ttsFailed TtsCache::ref() => не прошли самопроверку
 * @var string $studyLang ar | ru — у какого языка помечать «нет звука»
 * @var array<int, list<array{code: string, name_ru: string, name_ar: string, weight: int, counted: int, share: float}>> $progress
 *     entry_id => отрезки полосы прогресса смотрящего (Progress\Score::segments)
 * @var int $required N из настроек
 */
use Arab\ArabicText;
use Arab\Audio\TtsCache;
use Arab\Dictionary\Categories;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\Grammar;
use Arab\I18n;
use Arab\Progress\Score;
use Arab\View;

$pages = max(1, (int) ceil($total / EntryFilter::PAGE_SIZE));
$progressLabels = [Score::LEARNED => I18n::t('Изученные'), Score::LEARNING => I18n::t('В работе'), Score::NEW => I18n::t('Новые')];
// Ширина — классами (CSP не пускает style=""): отрезок — flex-grow по весу,
// заливка — bar-w-N с шагом 5 %.
$fillClass = static fn(float $share): string => 'bar-w-' . (int) (round($share * 20) * 5);
$exerciseName = static fn(array $segment): string => I18n::lang() === 'ar' ? $segment['name_ar'] : $segment['name_ru'];
?>
<div class="page-head">
    <h1><?= View::t('Словарь') ?> <span class="muted"><?= $total ?></span></h1>
    <a class="button" href="/entries/new">+ <?= View::t('Слово') ?></a>
</div>

<form class="search" method="get" action="/entries" role="search">
    <input type="search" name="q" value="<?= View::e($filter->query) ?>" placeholder="<?= View::t('Поиск: по-русски, по-арабски, транслитом') ?>" aria-label="<?= View::t('Поиск') ?>">
    <select name="category" aria-label="<?= View::t('Категория') ?>">
        <option value=""><?= View::t('Все категории') ?></option>
        <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id'] ?>" <?= (int) $category['id'] === $filter->categoryId ? 'selected' : '' ?>>
                <?= View::e(Categories::label($category)) ?> (<?= (int) $category['entry_count'] ?>)
            </option>
        <?php endforeach; ?>
    </select>
    <select name="kind" aria-label="<?= View::t('Тип') ?>">
        <option value=""><?= View::t('Слова и фразы') ?></option>
        <?php foreach (Grammar::KINDS as $kind => $label): ?>
            <option value="<?= View::e($kind) ?>" <?= $kind === $filter->kind ? 'selected' : '' ?>><?= View::e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="progress" aria-label="<?= View::t('Прогресс') ?>">
        <option value=""><?= View::t('Любой прогресс') ?></option>
        <?php foreach ($progressLabels as $status => $label): ?>
            <option value="<?= View::e($status) ?>" <?= $status === $filter->progress ? 'selected' : '' ?>><?= View::e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if ($filter->root !== null): ?>
        <input type="hidden" name="root" value="<?= View::e($filter->root) ?>">
    <?php endif; ?>
    <?php if ($filter->partOfSpeech !== null): ?>
        <input type="hidden" name="pos" value="<?= View::e($filter->partOfSpeech) ?>">
    <?php endif; ?>
    <?php if ($filter->withoutAudio): ?>
        <input type="hidden" name="audio" value="<?= View::e(EntryFilter::AUDIO_NONE) ?>">
    <?php endif; ?>
    <button type="submit"><?= View::t('Найти') ?></button>
</form>

<?php if ($filter->root !== null || $activeCategory !== null || $filter->partOfSpeech !== null || $filter->withoutAudio): ?>
    <p class="active-filters">
        <?php if ($filter->root !== null): ?>
            <?= View::t('Корень') ?> <span class="ar-inline" lang="ar" dir="rtl"><?= View::e(implode(' ', mb_str_split($filter->root))) ?></span>
            <a href="<?= View::e(View::url('/entries', $filter->params(['root' => null, 'page' => null]))) ?>" aria-label="<?= View::t('Снять фильтр по корню') ?>">×</a>
        <?php endif; ?>
        <?php if ($filter->partOfSpeech !== null): ?>
            <?= $filter->partOfSpeech === EntryFilter::POS_NONE ? View::t('Часть речи не указана') : View::t('Часть речи: {pos}', ['pos' => I18n::t(Grammar::PARTS_OF_SPEECH[$filter->partOfSpeech])]) ?>
            <a href="<?= View::e(View::url('/entries', $filter->params(['pos' => null, 'page' => null]))) ?>" aria-label="<?= View::t('Снять фильтр по части речи') ?>">×</a>
        <?php endif; ?>
        <?php if ($filter->withoutAudio): ?>
            <?= View::t('Без звукового файла') ?>
            <a href="<?= View::e(View::url('/entries', $filter->params(['audio' => null, 'page' => null]))) ?>" aria-label="<?= View::t('Снять фильтр по звуку') ?>">×</a>
        <?php endif; ?>
        <?php if ($activeCategory !== null): ?>
            <?= View::t('Категория «{name}»', ['name' => Categories::label($activeCategory)]) ?>
            <a href="<?= View::e(View::url('/entries', $filter->params(['category' => null, 'page' => null]))) ?>" aria-label="<?= View::t('Снять фильтр по категории') ?>">×</a>
            · <a href="<?= View::e(View::url('/entries/new', ['categories' => (int) $activeCategory['id']])) ?>"><?= View::t('добавить слово сюда') ?></a>
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php if ($entries === []): ?>
    <?php if ($filter->isEmpty()): ?>
        <p class="empty"><?= View::t('Словарь пуст.') ?> <a href="/entries/new"><?= View::t('Добавь первое слово') ?></a>.</p>
    <?php else: ?>
        <p class="empty"><?= View::t('Ничего не нашлось.') ?> <a href="/entries"><?= View::t('Показать всё') ?></a></p>
    <?php endif; ?>
<?php else: ?>
    <ul class="entries">
        <?php foreach ($entries as $entry): ?>
            <?php
            $ruRef = TtsCache::ref((string) $entry['translation_ru'], null, TtsCache::RU);
            $translit = $studyLang === 'ru' ? $entry['transliteration_ru'] : $entry['transliteration'];
            ?>
            <li class="entry-row" dir="ltr">
                <div class="entry-ru">
                    <?php View::partial('partials/speak', ['text' => $entry['translation_ru'], 'lang' => 'ru', 'recording' => $ruRecordingIds[(int) $entry['id']] ?? null, 'tts' => $ttsKeys[$ruRef] ?? null, 'ttsFailed' => isset($ttsFailed[$ruRef]), 'markMissing' => $studyLang === 'ru']); ?>
                    <a class="entry-translation" lang="ru" dir="auto" href="/entries/<?= (int) $entry['id'] ?>"><?= View::e($entry['translation_ru']) ?></a>
                </div>
                <div class="entry-translit translit" lang="<?= $studyLang === 'ru' ? 'ru-Latn' : 'ar-Latn' ?>"><?= View::e($translit) ?></div>
                <div class="entry-ar">
                    <a class="ar" lang="ar" dir="rtl" href="/entries/<?= (int) $entry['id'] ?>"><?= View::e($entry['arabic']) ?></a>
                    <?php View::partial('partials/speak', ['text' => $entry['arabic'], 'lang' => null, 'recording' => $recordingIds[(int) $entry['id']] ?? null, 'tts' => $ttsKeys['|' . $entry['arabic']] ?? null, 'ttsFailed' => isset($ttsFailed['|' . $entry['arabic']]), 'markMissing' => $studyLang === 'ar']); ?>
                </div>
                <?php $bar = $progress[(int) $entry['id']] ?? []; ?>
                <?php if ($bar !== []): ?>
                    <?php $barTitle = implode(' · ', array_map(static fn(array $seg): string => $exerciseName($seg) . ' ' . $seg['counted'] . '/' . $required, $bar)); ?>
                    <div class="progress" role="img" title="<?= View::e($barTitle) ?>" aria-label="<?= View::e($barTitle) ?>">
                        <?php foreach ($bar as $segment): ?>
                            <span class="progress-seg seg-g-<?= min(10, $segment['weight']) ?>"><span class="progress-fill <?= $fillClass($segment['share']) ?>"></span></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="entry-meta">
                    <?php if ($entry['kind'] === 'phrase'): ?><span class="badge"><?= View::t('фраза') ?></span><?php endif; ?>
                    <?php if (!ArabicText::hasHarakat($entry['arabic'])): ?><span class="badge badge-warn" title="<?= View::t('Без огласовок озвучка может прочитать слово неверно') ?>"><?= View::t('без огласовок') ?></span><?php endif; ?>
                    <?php View::partial('partials/category-chips', ['categories' => $entry['categories']]); ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($pages > 1): ?>
        <nav class="pager" aria-label="<?= View::t('Страницы') ?>">
            <?php if ($filter->page > 1): ?>
                <a href="<?= View::e(View::url('/entries', $filter->params(['page' => $filter->page - 1 > 1 ? $filter->page - 1 : null]))) ?>"><?= View::t('← назад') ?></a>
            <?php endif; ?>
            <span class="muted"><?= View::t('{page} из {pages}', ['page' => $filter->page, 'pages' => $pages]) ?></span>
            <?php if ($filter->page < $pages): ?>
                <a href="<?= View::e(View::url('/entries', $filter->params(['page' => $filter->page + 1]))) ?>"><?= View::t('дальше →') ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
