<?php
/**
 * @var Arab\Dictionary\EntryFilter $filter
 * @var list<array<string, mixed>> $entries
 * @var int $total
 * @var list<array<string, mixed>> $categories
 * @var array<string, mixed>|null $activeCategory
 * @var array<int, int> $recordingIds entry_id => id записи носителя
 * @var array<string, string> $ttsKeys "стиль|текст" => ключ кэша синтеза
 * @var array<string, string> $ttsFailed "стиль|текст" => не прошли самопроверку
 */
use Arab\ArabicText;
use Arab\Dictionary\Categories;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\Grammar;
use Arab\View;

$pages = max(1, (int) ceil($total / EntryFilter::PAGE_SIZE));
?>
<div class="page-head">
    <h1>Словарь <span class="muted"><?= $total ?></span></h1>
    <a class="button" href="/entries/new">+ Слово</a>
</div>

<form class="search" method="get" action="/entries" role="search">
    <input type="search" name="q" value="<?= View::e($filter->query) ?>" placeholder="Поиск: по-русски, по-арабски, транслитом" aria-label="Поиск">
    <select name="category" aria-label="Категория">
        <option value="">Все категории</option>
        <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id'] ?>" <?= (int) $category['id'] === $filter->categoryId ? 'selected' : '' ?>>
                <?= View::e(Categories::label($category)) ?> (<?= (int) $category['entry_count'] ?>)
            </option>
        <?php endforeach; ?>
    </select>
    <select name="kind" aria-label="Тип">
        <option value="">Слова и фразы</option>
        <?php foreach (Grammar::KINDS as $kind => $label): ?>
            <option value="<?= View::e($kind) ?>" <?= $kind === $filter->kind ? 'selected' : '' ?>><?= View::e($label) ?></option>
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
    <button type="submit">Найти</button>
</form>

<?php if ($filter->root !== null || $activeCategory !== null || $filter->partOfSpeech !== null || $filter->withoutAudio): ?>
    <p class="active-filters">
        <?php if ($filter->root !== null): ?>
            Корень <span class="ar-inline" lang="ar" dir="rtl"><?= View::e(implode(' ', mb_str_split($filter->root))) ?></span>
            <a href="<?= View::e(View::url('/entries', $filter->params(['root' => null, 'page' => null]))) ?>" aria-label="Снять фильтр по корню">×</a>
        <?php endif; ?>
        <?php if ($filter->partOfSpeech !== null): ?>
            <?= $filter->partOfSpeech === EntryFilter::POS_NONE ? 'Часть речи не указана' : 'Часть речи: ' . View::e(Grammar::PARTS_OF_SPEECH[$filter->partOfSpeech]) ?>
            <a href="<?= View::e(View::url('/entries', $filter->params(['pos' => null, 'page' => null]))) ?>" aria-label="Снять фильтр по части речи">×</a>
        <?php endif; ?>
        <?php if ($filter->withoutAudio): ?>
            Без звукового файла
            <a href="<?= View::e(View::url('/entries', $filter->params(['audio' => null, 'page' => null]))) ?>" aria-label="Снять фильтр по звуку">×</a>
        <?php endif; ?>
        <?php if ($activeCategory !== null): ?>
            Категория «<?= View::e(Categories::label($activeCategory)) ?>»
            <a href="<?= View::e(View::url('/entries', $filter->params(['category' => null, 'page' => null]))) ?>" aria-label="Снять фильтр по категории">×</a>
            · <a href="<?= View::e(View::url('/entries/new', ['categories' => (int) $activeCategory['id']])) ?>">добавить слово сюда</a>
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php if ($entries === []): ?>
    <?php if ($filter->isEmpty()): ?>
        <p class="empty">Словарь пуст. <a href="/entries/new">Добавь первое слово</a>.</p>
    <?php else: ?>
        <p class="empty">Ничего не нашлось. <a href="/entries">Показать всё</a></p>
    <?php endif; ?>
<?php else: ?>
    <ul class="entries">
        <?php foreach ($entries as $entry): ?>
            <li class="entry-row">
                <div class="entry-ar">
                    <a class="ar" lang="ar" dir="rtl" href="/entries/<?= (int) $entry['id'] ?>"><?= View::e($entry['arabic']) ?></a>
                    <?php View::partial('partials/speak', ['text' => $entry['arabic'], 'lang' => null, 'recording' => $recordingIds[(int) $entry['id']] ?? null, 'tts' => $ttsKeys['|' . $entry['arabic']] ?? null, 'ttsFailed' => isset($ttsFailed['|' . $entry['arabic']])]); ?>
                </div>
                <div class="entry-main">
                    <a class="entry-translation" href="/entries/<?= (int) $entry['id'] ?>"><?= View::e($entry['translation_ru']) ?></a>
                    <?php if ($entry['transliteration'] !== null): ?>
                        <span class="translit"><?= View::e($entry['transliteration']) ?></span>
                    <?php endif; ?>
                    <div class="entry-meta">
                        <?php if ($entry['kind'] === 'phrase'): ?><span class="badge">фраза</span><?php endif; ?>
                        <?php if (!ArabicText::hasHarakat($entry['arabic'])): ?><span class="badge badge-warn" title="Без огласовок озвучка может прочитать слово неверно">без огласовок</span><?php endif; ?>
                        <?php View::partial('partials/category-chips', ['categories' => $entry['categories']]); ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($pages > 1): ?>
        <nav class="pager" aria-label="Страницы">
            <?php if ($filter->page > 1): ?>
                <a href="<?= View::e(View::url('/entries', $filter->params(['page' => $filter->page - 1 > 1 ? $filter->page - 1 : null]))) ?>">← назад</a>
            <?php endif; ?>
            <span class="muted"><?= $filter->page ?> из <?= $pages ?></span>
            <?php if ($filter->page < $pages): ?>
                <a href="<?= View::e(View::url('/entries', $filter->params(['page' => $filter->page + 1]))) ?>">дальше →</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
